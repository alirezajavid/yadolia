<?php

declare(strict_types=1);

namespace App\Modules\School\Http;

use App\Modules\School\Application\SchoolService;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SchoolController
{
    public function __construct(private SchoolService $schools) {}

    private function actor(Request $r): IdentityContext
    {
        return IdentityContext::from($r);
    }

    public function index(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Admin);

        $managers = DB::table('memberships as m')->join('membership_roles as r', 'r.membership_id', '=', 'm.id')
            ->join('users as u', 'u.id', '=', 'm.user_id')->whereColumn('m.school_id', 'sc.id')
            ->where('r.role', 'manager')->where('m.active', true)->orderBy('m.id')->limit(1);

        $schools = DB::table('schools as sc')
            ->leftJoin('school_subscriptions as sub', function ($join) {
                $join->on('sub.school_id', '=', 'sc.id')->whereNull('sub.ended_at');
            })->leftJoin('subscription_plans as p', 'p.id', '=', 'sub.plan_id')
            ->select('sc.*', 'sub.state as subscription_state', 'p.title as plan_title', 'p.kind as plan_kind')
            ->addSelect(['manager_id' => (clone $managers)->select('u.id'), 'manager_name' => (clone $managers)->select('u.name')])
            ->orderBy('sc.name')->paginate(50);
        $grades = DB::table('school_grades')->whereIn('school_id', $schools->pluck('id'))->get()->groupBy('school_id');
        $schools->through(function ($row) use ($grades) {
            $row->grade_ids = $grades->get($row->id, collect())->pluck('grade_id')->values();

            return $row;
        });

        return response()->json($schools);
    }

    public function create(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Admin);
        $data = $r->validate(['name' => 'required|string|max:120', 'slug' => 'required|string|max:80|regex:/^[a-z0-9-]+$/|unique:schools,slug', 'manager_name' => 'required_without:manager_id|string|max:120', 'manager_id' => 'required_without:manager_name|integer|exists:users,id', 'address' => 'required_with:manager_id|string|max:500', 'grade_ids' => 'required_with:manager_id|array|min:1', 'grade_ids.*' => 'integer|distinct|exists:grades,id']);

        return response()->json($this->schools->createSchool($this->actor($r), $data), 201);
    }

    public function update(Request $r): JsonResponse
    {
        $actor = $this->actor($r);
        $actor->allow(Role::Admin);
        $id = $r->route('school');
        $data = $r->validate(['name' => 'required|string|max:120', 'active' => 'required|boolean', 'manager_id' => 'required_with:manager_name|integer|exists:users,id', 'manager_name' => 'sometimes|required|string|max:120', 'address' => 'sometimes|required|string|max:500', 'grade_ids' => 'sometimes|required|array|min:1', 'grade_ids.*' => 'integer|distinct|exists:grades,id']);
        DB::transaction(function () use ($id, $data, $actor): void {
            abort_unless(DB::table('schools')->where('id', $id)->lockForUpdate()->first(), 404);
            if (isset($data['manager_id'], $data['manager_name'])) {
                abort_unless(DB::table('memberships as m')->join('membership_roles as r', 'r.membership_id', '=', 'm.id')
                    ->where('m.school_id', $id)->where('m.user_id', $data['manager_id'])->where('m.active', true)->where('r.role', 'manager')->exists(), 422, 'شناسه مدیر متعلق به این مدرسه نیست.');
                DB::table('users')->where('id', $data['manager_id'])->update(['name' => $data['manager_name'], 'updated_at' => now()]);
            } elseif (isset($data['manager_id'])) {
                $this->schools->setManager((string) $id, (string) $data['manager_id']);
            }
            if (isset($data['grade_ids'])) {
                $this->schools->setGrades((string) $id, $data['grade_ids']);
            }
            $fields = ['name' => $data['name'], 'active' => $data['active'], 'updated_at' => now()];
            if (isset($data['address'])) {
                $fields['address'] = $data['address'];
            }
            DB::table('schools')->where('id', $id)->update($fields);
            DB::table('audit_logs')->insert(['school_id' => $id, 'actor_id' => $actor->userId, 'entity_id' => $id, 'action' => 'school.updated', 'created_at' => now()]);
        });

        return response()->json(['message' => 'مدرسه ذخیره شد.']);
    }

    public function disable(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Admin);
        abort_unless(DB::table('schools')->where('id', $r->route('school'))->exists(), 404);
        DB::table('schools')->where('id', $r->route('school'))->update(['active' => false, 'updated_at' => now()]);

        return response()->json(['message' => 'مدرسه غیرفعال شد.']);
    }

    public function planUpdate(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Admin);
        $id = $r->route('plan');
        $data = $r->validate(['title' => 'required|string|max:120', 'max_classrooms' => 'present|nullable|integer|min:1|max:100000', 'max_students_per_classroom' => 'present|nullable|integer|min:1|max:100000']);
        DB::transaction(function () use ($id, $data): void {
            abort_unless(DB::table('subscription_plans')->where('id', $id)->where('kind', 'paid')->lockForUpdate()->first(), 404);
            abort_if(DB::table('school_subscriptions')->where('plan_id', $id)->exists(), 409, 'پلن استفاده‌شده تغییر نمی‌کند؛ پلن جدید تعریف کنید.');
            DB::table('subscription_plans')->where('id', $id)->update([...$data, 'updated_at' => now()]);
        });

        return response()->json(['message' => 'پلن ذخیره شد.']);
    }

    public function planDelete(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Admin);
        $id = $r->route('plan');
        DB::transaction(function () use ($id): void {
            abort_unless(DB::table('subscription_plans')->where('id', $id)->where('kind', 'paid')->lockForUpdate()->first(), 404);
            abort_if(DB::table('school_subscriptions')->where('plan_id', $id)->exists(), 409, 'پلن استفاده‌شده قابل حذف نیست.');
            DB::table('subscription_plans')->where('id', $id)->delete();
        });

        return response()->json(['message' => 'پلن حذف شد.']);
    }

    public function planIndex(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Admin);

        return response()->json(DB::table('subscription_plans')->orderBy('title')->paginate(50));
    }

    public function planCreate(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Admin);
        $data = $r->validate(['key' => 'required|string|max:80|regex:/^[a-z0-9-]+$/|unique:subscription_plans,key', 'title' => 'required|string|max:120',
            'max_classrooms' => 'present|nullable|integer|min:1|max:100000', 'max_students_per_classroom' => 'present|nullable|integer|min:1|max:100000']);
        $id = (string) DB::table('subscription_plans')->insertGetId([...$data, 'kind' => 'paid', 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id], 201);
    }

    public function activate(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Admin);
        $data = $r->validate(['plan_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/']);
        $this->schools->activatePlan($this->actor($r), $r->route('school'), $data['plan_id']);

        return response()->json(['message' => 'پلن فعال شد.']);
    }

    public function school(Request $r): JsonResponse
    {
        $actor = $this->actor($r);
        $actor->allow(Role::Manager, Role::Teacher, Role::Student, Role::Parent);
        $school = DB::table('schools')->where('id', $actor->school())->select('id', 'name', 'slug', 'student_auth_mode', 'branding')->first();
        abort_unless($school, 404);
        $school->branding = $school->branding ? json_decode($school->branding, true) : null;

        return response()->json($school);
    }

    public function branding(Request $r): JsonResponse
    {
        $actor = $this->actor($r);
        $actor->allow(Role::Manager);
        $data = $r->validate(['display_name' => 'required|string|max:120', 'primary' => 'required|regex:/^#[0-9A-Fa-f]{6}$/', 'secondary' => 'required|regex:/^#[0-9A-Fa-f]{6}$/']);
        DB::transaction(function () use ($actor, $data) {
            DB::table('schools')->where('id', $actor->school())->update(['branding' => json_encode($data, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            DB::table('audit_logs')->insert(['school_id' => $actor->school(), 'actor_id' => $actor->userId, 'action' => 'school.branding.changed', 'entity_id' => $actor->school(), 'created_at' => now()]);
        });

        return response()->json($data);
    }

    public function subscription(Request $r): JsonResponse
    {
        $actor = $this->actor($r);
        $actor->allow(Role::Manager);
        $school = $actor->school();
        $sub = DB::table('school_subscriptions as s')->join('subscription_plans as p', 'p.id', '=', 's.plan_id')->where('s.school_id', $school)
            ->whereNull('s.ended_at')->select('s.state', 's.ends_at', 'p.title', 'p.kind', 'p.max_classrooms', 'p.max_students_per_classroom')->first();

        return response()->json(['subscription' => $sub, 'active_classrooms' => DB::table('classrooms')->where('school_id', $school)->where('state', 'active')->count()]);
    }

    public function staff(Request $r): JsonResponse
    {
        $actor = $this->actor($r);
        $actor->allow(Role::Manager);

        return response()->json(DB::table('memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->join('membership_roles as mr', 'mr.membership_id', '=', 'm.id')
            ->where('m.school_id', $actor->school())->whereIn('mr.role', ['teacher', 'parent'])->select('m.id', 'u.name', 'mr.role', 'm.active')->orderBy('u.name')->paginate(50));
    }

    public function inviteStaff(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Manager);
        $data = $r->validate(['name' => 'required|string|max:120', 'role' => 'required|in:teacher,parent']);

        return response()->json($this->schools->inviteStaff($this->actor($r), $data['name'], Role::from($data['role'])), 201);
    }

    public function years(Request $r): JsonResponse
    {
        $actor = $this->actor($r);
        $actor->allow(Role::Manager);

        return response()->json(DB::table('academic_years')->where('school_id', $actor->school())->orderByDesc('starts_on')->paginate(50));
    }

    public function createYear(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Manager);
        $data = $r->validate(['title' => 'required|string|max:80', 'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'required|date_format:Y-m-d|after:starts_on']);

        return response()->json(['id' => $this->schools->createYear($this->actor($r), $data)], 201);
    }

    public function classrooms(Request $r): JsonResponse
    {
        return response()->json($this->schools->classrooms($this->actor($r)));
    }

    public function createClass(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Manager);
        $data = $r->validate(['name' => 'required|string|max:100', 'academic_year_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/', 'grade_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/']);

        return response()->json(['id' => $this->schools->createClass($this->actor($r), $data)], 201);
    }

    public function assignments(Request $r): JsonResponse
    {
        return response()->json($this->schools->assignments($this->actor($r), $r->route('classroom')));
    }

    public function assign(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Manager);
        $data = $r->validate(['teacher_membership_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/', 'subject_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/']);

        return response()->json(['id' => $this->schools->assign($this->actor($r), $r->route('classroom'), $data)], 201);
    }

    public function students(Request $r): JsonResponse
    {
        return response()->json($this->schools->students($this->actor($r), $r->route('classroom')));
    }

    public function createStudent(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Manager, Role::Teacher);
        $data = $r->validate(['display_name' => 'required|string|max:120']);

        return response()->json($this->schools->createStudent($this->actor($r), $r->route('classroom'), $data['display_name']), 201);
    }

    public function issueLink(Request $r): JsonResponse
    {
        $grant = $this->schools->studentLink($this->actor($r), $r->route('classroom'), $r->route('student'), true);
        $origin = config('yadolia.origins.student');
        if (is_string($origin) && $origin !== '') {
            $grant['url'] = rtrim($origin, '/').'/#/login?token='.$grant['token'];
        }

        return response()->json($grant, 201);
    }

    public function revokeLink(Request $r): JsonResponse
    {
        $this->schools->studentLink($this->actor($r), $r->route('classroom'), $r->route('student'), false);

        return response()->json(['message' => 'لینک باطل شد.']);
    }

    public function authMode(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Manager);
        $data = $r->validate(['mode' => 'required|in:link_only,password_only,both']);
        $this->schools->authMode($this->actor($r), $data['mode']);

        return response()->json(['mode' => $data['mode']]);
    }

    public function requestSchool(Request $r): JsonResponse
    {
        $origin = config('yadolia.origins.public');
        abort_unless(is_string($origin) && $origin !== '' && $r->header('Origin') === $origin, 403);
        $data = $r->validate(['school_name' => 'required|string|max:120', 'contact_name' => 'required|string|max:120', 'contact_email' => 'nullable|required_without:contact_phone|email|max:254', 'contact_phone' => 'nullable|required_without:contact_email|string|max:40', 'message' => 'nullable|string|max:2000', 'consent' => 'required|accepted', 'consent_version' => 'required|string|max:30']);
        unset($data['consent']);
        $id = (string) DB::table('school_access_requests')->insertGetId([...$data, 'consent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['reference' => $id, 'message' => 'درخواست ثبت شد.'], 201);
    }

    public function requests(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Admin);

        return response()->json(DB::table('school_access_requests')->orderByDesc('created_at')->paginate(50));
    }

    public function closeRequest(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Admin);
        $q = DB::table('school_access_requests')->where('id', $r->route('schoolRequest'));
        abort_unless($q->exists(), 404);
        $q->update(['state' => 'closed', 'updated_at' => now()]);

        return response()->json(['message' => 'درخواست بسته شد.']);
    }

    public function archiveClass(Request $r): JsonResponse
    {
        $this->schools->archiveClass($this->actor($r), $r->route('classroom'));

        return response()->json(['message' => 'کلاس بایگانی شد.']);
    }

    public function endAssignment(Request $r): JsonResponse
    {
        $this->schools->endAssignment($this->actor($r), $r->route('classroom'), $r->route('assignment'));

        return response()->json(['message' => 'تخصیص پایان یافت.']);
    }

    public function endEnrollment(Request $r): JsonResponse
    {
        $this->schools->endEnrollment($this->actor($r), $r->route('classroom'), $r->route('student'));

        return response()->json(['message' => 'ثبت نام پایان یافت.']);
    }

    public function verifyParent(Request $r): JsonResponse
    {
        $this->actor($r)->allow(Role::Manager);
        $r->validate(['consent_verified' => 'required|accepted']);
        $this->schools->linkParent($this->actor($r), $r->route('parent'), $r->route('student'), true);

        return response()->json(['message' => 'رابطه والد تایید شد.'], 201);
    }

    public function revokeParent(Request $r): JsonResponse
    {
        $this->schools->linkParent($this->actor($r), $r->route('parent'), $r->route('student'), false);

        return response()->json(['message' => 'رابطه والد ابطال شد.']);
    }

    public function children(Request $r): JsonResponse
    {
        return response()->json($this->schools->children($this->actor($r)));
    }
}
