<?php

declare(strict_types=1);

namespace App\Modules\Assignment\Application;

use App\Modules\Game\Application\GameCatalog;
use App\Modules\Game\Domain\Arithmetic;
use App\Modules\Subscription\Application\Entitlements;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AssignmentService
{
    public function __construct(private GameCatalog $games, private Entitlements $entitlements) {}

    private function teaching(IdentityContext $actor, string $classroom, string $subject): void
    {
        $actor->allow(Role::Teacher, Role::Manager);
        if ($actor->role === Role::Teacher) {
            abort_unless(DB::table('teacher_assignments as ta')->join('classroom_subjects as cs', 'cs.id', '=', 'ta.classroom_subject_id')->where('ta.school_id', $actor->school())->where('cs.school_id', $actor->school())->where('ta.teacher_membership_id', $actor->membershipId)->where('cs.classroom_id', $classroom)->where('cs.subject_id', $subject)->where('ta.starts_at', '<=', now())->whereNull('ta.ends_at')->exists(), 404);
        }
    }

    public function create(IdentityContext $actor, array $data): string
    {
        $actor->allow(Role::Teacher, Role::Manager);

        return DB::transaction(function () use ($actor, $data) {
            $school = $actor->school();
            $this->entitlements->lock($school);
            $game = $this->games->published($actor, $data['game_version_id']);
            $class = DB::table('classrooms')->where('school_id', $school)->where('id', $data['classroom_id'])->where('state', 'active')->first();
            abort_unless($class, 404);
            abort_unless(DB::table('subjects')->where('id', $game->subject_id)->where('grade_id', $class->grade_id)->exists(), 422);
            $this->teaching($actor, $class->id, $game->subject_id);
            $students = DB::table('enrollments as e')->join('student_profiles as p', 'p.id', '=', 'e.student_id')->where('e.school_id', $school)->where('p.school_id', $school)->where('e.classroom_id', $class->id)->whereNull('e.left_at')->where('e.joined_at', '<=', now())->where('p.active', true);
            if (! empty($data['student_ids'])) {
                $students->whereIn('e.student_id', $data['student_ids']);
            }
            $ids = $students->distinct()->pluck('e.student_id')->all();
            abort_if(count($ids) === 0, 422, 'دانش آموزی برای تخصیص یافت نشد.');
            abort_if(! empty($data['student_ids']) && count($ids) !== count($data['student_ids']), 404);
            $starts = isset($data['starts_at']) ? Carbon::parse($data['starts_at'])->utc() : now();
            $due = isset($data['due_at']) ? Carbon::parse($data['due_at'])->utc() : null;
            abort_if($due && ($due <= $starts || $due <= now()), 422, 'مهلت معتبر نیست.');
            $id = (string) Str::ulid();
            DB::table('game_assignments')->insert(['id' => $id, 'school_id' => $school, 'game_version_id' => $game->id, 'classroom_id' => $class->id, 'actor_membership_id' => $actor->membershipId, 'starts_at' => $starts, 'due_at' => $due, 'attempt_limit' => $data['attempt_limit'] ?? null, 'mandatory' => $data['mandatory'] ?? false, 'created_at' => now(), 'updated_at' => now()]);
            $stage = DB::table('game_stages')->where('game_version_id', $game->id)->orderBy('position')->first();
            foreach ($ids as $student) {
                DB::table('game_recipients')->insert(['school_id' => $school, 'assignment_id' => $id, 'student_id' => $student]);
                DB::table('game_stage_progress')->insert(['school_id' => $school, 'assignment_id' => $id, 'student_id' => $student, 'stage_id' => $stage->id, 'unlocked_at' => now()]);
            }

            return $id;
        });
    }

    public function staffAssignment(IdentityContext $actor, string $id): object
    {
        $actor->allow(Role::Teacher, Role::Manager);
        $a = DB::table('game_assignments as a')->join('game_versions as v', 'v.id', '=', 'a.game_version_id')->where('a.school_id', $actor->school())->where('a.id', $id)->select('a.*', 'v.subject_id', 'v.title')->first();
        abort_unless($a, 404);
        $this->teaching($actor, $a->classroom_id, $a->subject_id);

        return $a;
    }

    public function staffList(IdentityContext $actor)
    {
        $actor->allow(Role::Teacher, Role::Manager);
        $q = DB::table('game_assignments as a')->join('game_versions as v', 'v.id', '=', 'a.game_version_id')->where('a.school_id', $actor->school());
        if ($actor->role === Role::Teacher) {
            $q->whereExists(function ($q) use ($actor) {
                $q->selectRaw('1')->from('teacher_assignments as ta')->join('classroom_subjects as cs', 'cs.id', '=', 'ta.classroom_subject_id')->where('ta.school_id', $actor->school())->where('cs.school_id', $actor->school())->whereColumn('cs.classroom_id', 'a.classroom_id')->whereColumn('cs.subject_id', 'v.subject_id')->where('ta.teacher_membership_id', $actor->membershipId)->whereNull('ta.ends_at')->where('ta.starts_at', '<=', now());
            });
        }

        return $q->select('a.id', 'a.classroom_id', 'a.game_version_id', 'a.starts_at', 'a.due_at', 'a.mandatory', 'a.state', 'v.title')->orderByDesc('a.created_at')->paginate(50);
    }

    public function studentId(IdentityContext $actor): string
    {
        $actor->allow(Role::Student);
        $id = DB::table('student_profiles')->where('school_id', $actor->school())->where('membership_id', $actor->membershipId)->where('active', true)->value('id');
        abort_unless($id, 403);

        return $id;
    }

    private function studentQuery(IdentityContext $actor, string $student)
    {
        return DB::table('game_recipients as r')->join('game_assignments as a', 'a.id', '=', 'r.assignment_id')->join('game_versions as v', 'v.id', '=', 'a.game_version_id')->join('classrooms as c', 'c.id', '=', 'a.classroom_id')
            ->where('r.school_id', $actor->school())->where('a.school_id', $actor->school())->where('c.school_id', $actor->school())->where('r.student_id', $student)
            ->where('a.state', 'active')->where('c.state', 'active')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('enrollments as e')->whereColumn('e.classroom_id', 'a.classroom_id')->whereColumn('e.school_id', 'a.school_id')->where('e.student_id', $student)->where('e.joined_at', '<=', now())->whereNull('e.left_at'));
    }

    public function studentList(IdentityContext $actor)
    {
        return $this->studentQuery($actor, $this->studentId($actor))->select('a.id', 'a.game_version_id', 'a.starts_at', 'a.due_at', 'a.mandatory', 'v.title')->orderByDesc('a.created_at')->paginate(50);
    }

    public function studentAssignment(IdentityContext $actor, string $id, bool $play = false): object
    {
        $student = $this->studentId($actor);
        $a = $this->studentQuery($actor, $student)->where('a.id', $id)->select('a.*', 'v.title', 'v.definition_json')->first();
        abort_unless($a, 404);
        if ($play) {
            abort_if(Carbon::parse($a->starts_at) > now() || ($a->due_at && Carbon::parse($a->due_at) <= now()), 409, 'زمان انجام بازی فعال نیست.');
        }

        return $a;
    }

    public function stages(IdentityContext $actor, string $id): array
    {
        $a = $this->studentAssignment($actor, $id);
        $student = $this->studentId($actor);

        return DB::table('game_stages as s')->leftJoin('game_stage_progress as p', function ($j) use ($actor, $student, $id) {
            $j->on('p.stage_id', '=', 's.id')->where('p.school_id', $actor->school())->where('p.assignment_id', $id)->where('p.student_id', $student);
        })->where('s.game_version_id', $a->game_version_id)->select('s.id', 's.position', 's.title', 'p.unlocked_at', 'p.passed_at')->orderBy('s.position')->get()->all();
    }

    public function overrideStage(IdentityContext $actor, string $assignment, array $data): void
    {
        DB::transaction(function () use ($actor, $assignment, $data) {
            $school = $actor->school();
            $this->entitlements->lock($school);
            $a = $this->staffAssignment($actor, $assignment);
            abort_unless(DB::table('game_recipients')->where('school_id', $school)->where('assignment_id', $assignment)->where('student_id', $data['student_id'])->exists(), 404);
            $stage = DB::table('game_stages')->where('id', $data['stage_id'])->where('game_version_id', $a->game_version_id)->first();
            abort_unless($stage, 404);
            $key = ['school_id' => $school, 'assignment_id' => $assignment, 'student_id' => $data['student_id'], 'stage_id' => $stage->id];
            if ($data['action'] === 'approve') {
                abort_unless(DB::table('game_stage_progress')->where($key)->exists(), 409);
                DB::table('game_stage_progress')->where($key)->whereNull('passed_at')->update(['passed_at' => now()]);
                $next = DB::table('game_stages')->where('game_version_id', $a->game_version_id)->where('position', $stage->position + 1)->first();
                if ($next) {
                    DB::table('game_stage_progress')->insertOrIgnore([...$key, 'stage_id' => $next->id, 'unlocked_at' => now()]);
                }
            } else {
                DB::table('game_stage_progress')->insertOrIgnore([...$key, 'unlocked_at' => now()]);
            }
            DB::table('stage_overrides')->insert(['id' => (string) Str::ulid(), ...$key, 'actor_membership_id' => $actor->membershipId, 'action' => $data['action'], 'reason' => $data['reason'], 'created_at' => now()]);
        });
    }

    public function studentRecommendations(IdentityContext $actor): array
    {
        $student = $this->studentId($actor);
        $school = $actor->school();

        $due = DB::table('skill_review_schedules')->where('school_id', $school)->where('student_id', $student)->where('due_at', '<=', now())->pluck('skill_version_id')->all();
        if (! $due) {
            return [];
        }
        $available = $this->studentQuery($actor, $student)->where('a.starts_at', '<=', now())->where(fn ($q) => $q->whereNull('a.due_at')->orWhere('a.due_at', '>', now()));
        $bank = (clone $available)->whereExists(function ($q) use ($school, $student) {
            $q->selectRaw('1')->from('game_stages as gs')->join('game_stage_questions as gq', 'gq.stage_id', '=', 'gs.id')->join('question_version_skills as qs', 'qs.question_version_id', '=', 'gq.question_version_id')
                ->join('skill_review_schedules as rs', 'rs.skill_version_id', '=', 'qs.skill_version_id')->whereColumn('gs.game_version_id', 'a.game_version_id')->where('rs.school_id', $school)->where('rs.student_id', $student)->where('rs.due_at', '<=', now());
        })->select('a.id', 'v.title')->orderBy('a.due_at')->limit(20)->get()->keyBy('id')->all();
        if (count($bank) >= 20) {
            return array_values($bank);
        }
        foreach ($available->select('a.id', 'a.game_version_id', 'v.title')->orderBy('a.due_at')->limit(100)->get() as $assignment) {
            if (isset($bank[$assignment->id])) {
                continue;
            }
            foreach (DB::table('game_stages')->where('game_version_id', $assignment->game_version_id)->pluck('rules_json') as $json) {
                $rules = json_decode($json, true);
                if (isset($rules['generator']) && array_intersect($due, array_column((new Arithmetic)->candidates($rules['generator']), 'skill_version_id'))) {
                    $bank[$assignment->id] = ['id' => $assignment->id, 'title' => $assignment->title];
                    break;
                }
            }
            if (count($bank) >= 20) {
                break;
            }
        }

        return array_values($bank);
    }
}
