<?php

declare(strict_types=1);

namespace App\Modules\School\Application;

use App\Modules\Identity\Application\IdentityService;
use App\Modules\Subscription\Application\Entitlements;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Support\Facades\DB;

final class SchoolService
{
    public function __construct(private IdentityService $identity, private Entitlements $entitlements) {}

    private function audit(IdentityContext $actor, string $school, string $action, string $entity, ?array $diff = null): void
    {
        DB::table('audit_logs')->insert(['school_id' => $school, 'actor_id' => $actor->userId, 'action' => $action, 'redacted_diff' => $diff ? json_encode($diff, JSON_THROW_ON_ERROR) : null, 'entity_id' => $entity, 'created_at' => now()]);
    }

    public function createSchool(IdentityContext $actor, array $data): array
    {
        $actor->allow(Role::Admin);

        return DB::transaction(function () use ($actor, $data) {
            $plan = DB::table('subscription_plans')->where('key', 'trial-v1')->first();
            abort_unless($plan, 503, 'پلن آزمایشی تعریف نشده است.');
            $school = (string) DB::table('schools')->insertGetId(['name' => $data['name'], 'slug' => $data['slug'], 'address' => $data['address'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('school_subscriptions')->insert(['school_id' => $school, 'plan_id' => $plan->id, 'state' => 'trialing', 'starts_at' => now(), 'activated_by' => $actor->userId, 'created_at' => now(), 'updated_at' => now()]);
            if (isset($data['grade_ids'])) {
                $this->setGrades($school, $data['grade_ids']);
            }
            if (isset($data['manager'])) {
                $managerId = (string) DB::table('users')->insertGetId([
                    'first_name' => $data['manager']['first_name'],
                    'last_name' => $data['manager']['last_name'],
                    'national_id' => $data['manager']['national_id'],
                    'mobile' => $data['manager']['mobile'],
                    'username' => $data['manager']['username'],
                    'password' => $data['manager']['password'],
                    'name' => $data['manager']['name'],
                    'manager_candidate' => true,
                    'active' => true,
                    'super_admin' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $membership = $this->setManager($school, $managerId);
            } elseif (isset($data['manager_id'])) {
                $membership = $this->setManager($school, (string) $data['manager_id']);
            } else {
                $membership = $this->identity->createMembership($school, $data['manager_name'], Role::Manager);
            }
            $token = isset($data['manager']) || isset($data['manager_id']) ? null : $this->identity->invite($school, $membership, Role::Manager);
            $this->audit($actor, $school, 'school.created', $school);

            return ['id' => $school, 'manager_id' => DB::table('memberships')->where('id', $membership)->value('user_id'), 'manager_membership_id' => $membership, 'invitation_token' => $token];
        });
    }

    public function setGrades(string $school, array $grades): void
    {
        abort_if(DB::table('classrooms')->where('school_id', $school)->where('state', 'active')->whereNotIn('grade_id', $grades)->exists(), 409, 'پایه دارای کلاس فعال را نمی‌توان حذف کرد.');
        DB::table('school_grades')->where('school_id', $school)->delete();
        foreach ($grades as $grade) {
            DB::table('school_grades')->insert(['school_id' => $school, 'grade_id' => $grade]);
        }
    }

    public function setManager(string $school, string $userId): string
    {
        $user = DB::table('users')->where('id', $userId)->where('active', true)->lockForUpdate()->first();
        abort_unless($user, 422, 'مدیر انتخاب‌شده فعال نیست.');
        abort_if((bool) $user->super_admin, 422, 'ادمین سامانه نمی‌تواند مدیر مدرسه باشد.');
        $eligible = $user->manager_candidate || DB::table('memberships as m')->join('membership_roles as r', 'r.membership_id', '=', 'm.id')
            ->where('m.user_id', $userId)->where('m.active', true)->where('r.role', 'manager')->exists();
        abort_unless($eligible, 422, 'کاربر انتخاب‌شده مدیر مدرسه نیست.');
        $membership = DB::table('memberships')->where('school_id', $school)->where('user_id', $userId)->first();
        abort_if($membership && ! $membership->active, 409, 'عضویت مدیر در این مدرسه غیرفعال است.');
        $membershipId = (string) ($membership?->id ?? DB::table('memberships')->insertGetId(['school_id' => $school, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]));
        $key = ['school_id' => $school, 'membership_id' => $membershipId, 'role' => 'manager'];
        if (! DB::table('membership_roles')->where($key)->exists()) {
            DB::table('membership_roles')->insert($key);
        }
        $old = DB::table('membership_roles as r')->join('memberships as m', 'm.id', '=', 'r.membership_id')
            ->where('r.school_id', $school)->where('r.role', 'manager')->where('r.membership_id', '!=', $membershipId)->pluck('m.user_id');
        DB::table('users')->whereIn('id', $old)->update(['manager_candidate' => true]);
        DB::table('membership_roles')->where('school_id', $school)->where('role', 'manager')->where('membership_id', '!=', $membershipId)->delete();
        DB::table('users')->where('id', $userId)->update(['manager_candidate' => true]);

        return $membershipId;
    }

    public function activatePlan(IdentityContext $actor, string $school, string $planId): void
    {
        $actor->allow(Role::Admin);
        DB::transaction(function () use ($actor, $school, $planId) {
            abort_unless(DB::table('schools')->where('id', $school)->lockForUpdate()->first(), 404);
            $plan = DB::table('subscription_plans')->where('id', $planId)->where('kind', 'paid')->first();
            abort_unless($plan, 422);
            DB::table('school_subscriptions')->where('school_id', $school)->whereNull('ended_at')->update(['ended_at' => now(), 'updated_at' => now()]);
            DB::table('school_subscriptions')->insert(['school_id' => $school, 'plan_id' => $planId, 'state' => 'active', 'starts_at' => now(), 'activated_by' => $actor->userId, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($actor, $school, 'subscription.activated', $planId);
        });
    }

    public function inviteStaff(IdentityContext $actor, string $name, Role $role): array
    {
        $actor->allow(Role::Manager);
        abort_unless(in_array($role, [Role::Teacher, Role::Parent], true), 422);

        return DB::transaction(function () use ($actor, $name, $role) {
            $school = $actor->school();
            $this->entitlements->lock($school);
            $membership = $this->identity->createMembership($school, $name, $role);
            $this->audit($actor, $school, 'member.invited', $membership);

            return ['id' => $membership, 'invitation_token' => $this->identity->invite($school, $membership, $role)];
        });
    }

    public function classrooms(IdentityContext $actor)
    {
        $actor->allow(Role::Manager, Role::Teacher);
        $q = DB::table('classrooms as c')->where('c.school_id', $actor->school());
        if ($actor->role === Role::Teacher) {
            $q->whereExists(function ($q) use ($actor) {
                $q->selectRaw('1')->from('classroom_subjects as cs')->join('teacher_assignments as ta', 'ta.classroom_subject_id', '=', 'cs.id')
                    ->whereColumn('cs.classroom_id', 'c.id')->whereColumn('cs.school_id', 'c.school_id')->where('ta.school_id', $actor->school())
                    ->where('ta.teacher_membership_id', $actor->membershipId)->where('ta.starts_at', '<=', now())->whereNull('ta.ends_at');
            });
        }

        return $q->orderBy('c.name')->paginate(50);
    }

    private function classroom(IdentityContext $actor, string $id): object
    {
        $actor->allow(Role::Manager, Role::Teacher);
        $school = $actor->school();
        $class = DB::table('classrooms')->where('school_id', $school)->where('id', $id)->first();
        abort_unless($class, 404);
        if ($actor->role === Role::Teacher) {
            abort_unless(DB::table('teacher_assignments as ta')->join('classroom_subjects as cs', 'cs.id', '=', 'ta.classroom_subject_id')
                ->where('ta.school_id', $school)->where('cs.school_id', $school)->where('cs.classroom_id', $id)->where('ta.teacher_membership_id', $actor->membershipId)
                ->where('ta.starts_at', '<=', now())->whereNull('ta.ends_at')->exists(), 404);
        }

        return $class;
    }

    public function createYear(IdentityContext $actor, array $data): string
    {
        $actor->allow(Role::Manager);

        return DB::transaction(function () use ($actor, $data) {
            $school = $actor->school();
            $this->entitlements->lock($school);
            abort_if(DB::table('academic_years')->where('school_id', $school)->where('title', $data['title'])->exists(), 409);
            $id = (string) DB::table('academic_years')->insertGetId(['school_id' => $school, ...$data, 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        });
    }

    public function createClass(IdentityContext $actor, array $data): string
    {
        $actor->allow(Role::Manager);

        return DB::transaction(function () use ($actor, $data) {
            $school = $actor->school();
            $plan = $this->entitlements->lock($school);
            $this->entitlements->classroom($school, $plan);
            abort_unless(DB::table('academic_years')->where('school_id', $school)->where('id', $data['academic_year_id'])->exists(), 404);
            abort_unless(DB::table('grades')->where('id', $data['grade_id'])->exists(), 422);
            $offered = DB::table('school_grades')->where('school_id', $school);
            abort_if((clone $offered)->exists() && ! $offered->where('grade_id', $data['grade_id'])->exists(), 422, 'این پایه در مدرسه تعریف نشده است.');
            if (isset($data['track_id'])) {
                abort_unless(DB::table('school_grade_tracks')->where('school_id', $school)->where('grade_id', $data['grade_id'])->where('track_id', $data['track_id'])->exists(), 422, 'این رشته در مدرسه تعریف نشده است.');
            } else {
                abort_if(DB::table('school_grade_tracks')->where('school_id', $school)->where('grade_id', $data['grade_id'])->exists(), 422, 'رشته کلاس را انتخاب کنید.');
            }
            abort_if(DB::table('classrooms')->where('school_id', $school)->where('academic_year_id', $data['academic_year_id'])->where('name', $data['name'])->exists(), 409);
            $id = (string) DB::table('classrooms')->insertGetId(['school_id' => $school, ...$data, 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        });
    }

    public function assignments(IdentityContext $actor, string $classroom)
    {
        $actor->allow(Role::Manager);
        $this->classroom($actor, $classroom);
        $school = $actor->school();

        return DB::table('teacher_assignments as a')
            ->join('classroom_subjects as cs', function ($join) {
                $join->on('cs.id', '=', 'a.classroom_subject_id')->on('cs.school_id', '=', 'a.school_id');
            })->join('subjects as s', 's.id', '=', 'cs.subject_id')
            ->join('memberships as m', function ($join) {
                $join->on('m.id', '=', 'a.teacher_membership_id')->on('m.school_id', '=', 'a.school_id');
            })->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('a.school_id', $school)->where('cs.classroom_id', $classroom)
            ->whereNull('a.ends_at')->select('a.id', 'u.name as teacher_name', 's.title as subject_title')
            ->orderBy('s.title')->orderBy('u.name')->paginate(50);
    }

    public function assign(IdentityContext $actor, string $classroom, array $data): string
    {
        $actor->allow(Role::Manager);

        return DB::transaction(function () use ($actor, $classroom, $data) {
            $school = $actor->school();
            $this->entitlements->lock($school);
            $class = $this->classroom($actor, $classroom);
            abort_unless($class->state === 'active', 409);
            abort_unless(DB::table('subjects')->where('id', $data['subject_id'])->where('grade_id', $class->grade_id)->exists(), 422);
            if ($class->track_id !== null) {
                abort_unless(DB::table('grade_track_subjects')->where('track_id', $class->track_id)->where('subject_id', $data['subject_id'])->exists(), 422, 'درس در برنامه این رشته وجود ندارد.');
            }
            abort_unless(DB::table('memberships as m')->join('membership_roles as r', 'r.membership_id', '=', 'm.id')->where('m.school_id', $school)->where('m.id', $data['teacher_membership_id'])
                ->where('m.active', true)->where('r.role', 'teacher')->exists(), 404);
            $subject = DB::table('classroom_subjects')->where('school_id', $school)->where('classroom_id', $classroom)->where('subject_id', $data['subject_id'])->first();
            $cs = $subject?->id;
            if (! $subject) {
                $cs = (string) DB::table('classroom_subjects')->insertGetId(['school_id' => $school, 'classroom_id' => $classroom, 'subject_id' => $data['subject_id']]);
            }
            abort_if(DB::table('teacher_assignments')->where('school_id', $school)->where('classroom_subject_id', $cs)->where('teacher_membership_id', $data['teacher_membership_id'])->whereNull('ends_at')->exists(), 409);
            $id = (string) DB::table('teacher_assignments')->insertGetId(['school_id' => $school, 'classroom_subject_id' => $cs, 'teacher_membership_id' => $data['teacher_membership_id'], 'starts_at' => now()]);

            return $id;
        });
    }

    public function students(IdentityContext $actor, string $classroom)
    {
        $this->classroom($actor, $classroom);

        return DB::table('enrollments as e')->join('student_profiles as p', 'p.id', '=', 'e.student_id')->where('e.school_id', $actor->school())->where('p.school_id', $actor->school())
            ->where('e.classroom_id', $classroom)->whereNull('e.left_at')->select('p.id', 'p.display_name', 'p.active')->orderBy('p.display_name')->paginate(50);
    }

    public function createStudent(IdentityContext $actor, string $classroom, string $name): array
    {
        return DB::transaction(function () use ($actor, $classroom, $name) {
            $school = $actor->school();
            $plan = $this->entitlements->lock($school);
            $class = $this->classroom($actor, $classroom);
            abort_unless($class->state === 'active', 409);
            $this->entitlements->student($school, $classroom, $plan);
            $membership = $this->identity->createMembership($school, $name, Role::Student);
            $id = (string) DB::table('student_profiles')->insertGetId(['school_id' => $school, 'membership_id' => $membership, 'display_name' => $name]);
            DB::table('enrollments')->insert(['school_id' => $school, 'student_id' => $id, 'classroom_id' => $classroom, 'joined_at' => now()]);
            $this->audit($actor, $school, 'student.created', $id);

            return ['id' => $id, 'invitation_token' => $this->identity->invite($school, $membership, Role::Student)];
        });
    }

    public function studentLink(IdentityContext $actor, string $classroom, string $student, bool $issue): array
    {
        return DB::transaction(function () use ($actor, $classroom, $student, $issue) {
            $school = $actor->school();
            if ($issue) {
                $this->entitlements->lock($school);
            } else {
                DB::table('schools')->where('id', $school)->lockForUpdate()->first();
            }
            $class = $this->classroom($actor, $classroom);
            abort_unless(DB::table('enrollments')->where('school_id', $school)->where('classroom_id', $classroom)->where('student_id', $student)->whereNull('left_at')->exists(), 404);
            $profile = DB::table('student_profiles')->where('school_id', $school)->where('id', $student)->where('active', true)->first();
            abort_unless($profile, 404);
            if ($issue) {
                abort_unless($class->state === 'active' && DB::table('schools')->where('id', $school)->value('student_auth_mode') !== 'password_only', 409);
            }
            DB::table('student_access_grants')->where('school_id', $school)->where('student_id', $student)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $this->audit($actor, $school, $issue ? 'student.link.issued' : 'student.link.revoked', $student);
            if (! $issue) {
                return [];
            }
            $token = bin2hex(random_bytes(32));
            $expiry = now()->addDays(max(1, min(365, (int) config('yadolia.student_link_days'))));
            DB::table('student_access_grants')->insert(['school_id' => $school, 'student_id' => $student, 'issued_by_membership_id' => $actor->membershipId, 'token_hash' => hash('sha256', $token), 'expires_at' => $expiry]);

            return ['token' => $token, 'expires_at' => $expiry->toISOString()];
        });
    }

    public function authMode(IdentityContext $actor, string $mode): void
    {
        $actor->allow(Role::Manager);
        $school = $actor->school();
        DB::transaction(function () use ($actor, $school, $mode) {
            $row = DB::table('schools')->where('id', $school)->lockForUpdate()->first();
            if ($row->student_auth_mode === $mode) {
                return;
            }
            if ($mode === 'password_only') {
                abort_if(DB::table('student_profiles as p')->join('memberships as m', 'm.id', '=', 'p.membership_id')->join('users as u', 'u.id', '=', 'm.user_id')
                    ->where('p.school_id', $school)->where('p.active', true)->where(fn ($q) => $q->whereNull('u.password')->orWhereNull('u.username'))->exists(), 409, 'ابتدا حساب همه دانش‌آموزان فعال شود.');
            }
            if ($mode === 'password_only') {
                DB::table('student_access_grants')->where('school_id', $school)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }
            DB::table('schools')->where('id', $school)->update(['student_auth_mode' => $mode, 'student_auth_epoch' => $row->student_auth_epoch + 1, 'updated_at' => now()]);
            $this->audit($actor, $school, 'student.auth_mode.changed', $school);
        });
    }

    public function archiveClass(IdentityContext $actor, string $id): void
    {
        $actor->allow(Role::Manager);
        $school = $actor->school();
        DB::transaction(function () use ($actor, $school, $id) {
            DB::table('schools')->where('id', $school)->lockForUpdate()->first();
            $this->classroom($actor, $id);
            DB::table('classrooms')->where('school_id', $school)->where('id', $id)->update(['state' => 'archived', 'updated_at' => now()]);
            $this->audit($actor, $school, 'classroom.archived', $id);
        });
    }

    public function endAssignment(IdentityContext $actor, string $classroom, string $assignment): void
    {
        $actor->allow(Role::Manager);
        $school = $actor->school();
        DB::transaction(function () use ($actor, $school, $classroom, $assignment) {
            DB::table('schools')->where('id', $school)->lockForUpdate()->first();
            $this->classroom($actor, $classroom);
            $ids = DB::table('classroom_subjects')->where('school_id', $school)->where('classroom_id', $classroom)->select('id');
            abort_unless(DB::table('teacher_assignments')->where('school_id', $school)->whereIn('classroom_subject_id', $ids)->where('id', $assignment)->whereNull('ends_at')->update(['ends_at' => now()]), 404);
            $this->audit($actor, $school, 'teacher.assignment.ended', $assignment);
        });
    }

    public function endEnrollment(IdentityContext $actor, string $classroom, string $student): void
    {
        $actor->allow(Role::Manager);
        $school = $actor->school();
        DB::transaction(function () use ($actor, $school, $classroom, $student) {
            DB::table('schools')->where('id', $school)->lockForUpdate()->first();
            $this->classroom($actor, $classroom);
            abort_unless(DB::table('enrollments')->where('school_id', $school)->where('classroom_id', $classroom)->where('student_id', $student)->whereNull('left_at')->update(['left_at' => now()]), 404);
            $this->audit($actor, $school, 'student.enrollment.ended', $student);
        });
    }

    public function linkParent(IdentityContext $actor, string $parent, string $student, bool $issue): void
    {
        $actor->allow(Role::Manager);
        $school = $actor->school();
        DB::transaction(function () use ($actor, $school, $parent, $student, $issue) {
            DB::table('schools')->where('id', $school)->lockForUpdate()->first();
            abort_unless(DB::table('memberships as m')->join('membership_roles as r', 'r.membership_id', '=', 'm.id')->where('m.school_id', $school)->where('m.id', $parent)->where('m.active', true)->where('r.role', 'parent')->exists(), 404);
            abort_unless(DB::table('student_profiles')->where('school_id', $school)->where('id', $student)->where('active', true)->exists(), 404);
            $q = DB::table('parent_links')->where('school_id', $school)->where('parent_membership_id', $parent)->where('student_id', $student)->whereNull('revoked_at');
            if ($issue) {
                abort_if($q->exists(), 409);
                DB::table('parent_links')->insert(['school_id' => $school, 'parent_membership_id' => $parent, 'student_id' => $student, 'verified_by_user_id' => $actor->userId, 'verified_at' => now()]);
            } else {
                abort_unless($q->update(['revoked_at' => now()]), 404);
            }
            $this->audit($actor, $school, $issue ? 'parent.link.verified' : 'parent.link.revoked', $student);
        });
    }

    public function children(IdentityContext $actor)
    {
        $actor->allow(Role::Parent);

        return DB::table('parent_links as l')->join('student_profiles as p', 'p.id', '=', 'l.student_id')->where('l.school_id', $actor->school())->where('p.school_id', $actor->school())->where('l.parent_membership_id', $actor->membershipId)->whereNull('l.revoked_at')->where('p.active', true)->select('p.id', 'p.display_name')->orderBy('p.display_name')->paginate(50);
    }
}
