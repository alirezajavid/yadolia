<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Http;

use App\Modules\Analytics\Application\SkillReports;
use App\Modules\Assessment\Application\Mastery;
use App\Modules\Assignment\Application\AssignmentService;
use App\Modules\Game\Domain\Arithmetic;
use App\Shared\Auth\IdentityContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ReportController
{
    public function __construct(private AssignmentService $assignments, private Mastery $mastery, private SkillReports $skillReports) {}

    private function period(Request $r): array
    {
        $validated = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $from = Carbon::parse($validated['from'] ?? now()->subDays(30)->toDateString())->startOfDay();
        $until = Carbon::parse($validated['to'] ?? now()->toDateString())->startOfDay()->addDay();
        abort_if($from >= $until || $from->diffInDays($until) > 366 || $until > now()->startOfDay()->addDay(), 422);

        return [$from->toDateTimeString(), $until->toDateTimeString()];
    }

    public function subjects(Request $r): JsonResponse
    {
        return response()->json($this->skillReports->subjects(IdentityContext::from($r), $r->route('classroom')));
    }

    public function classroom(Request $r): JsonResponse
    {
        $validated = $r->validate(['subject_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/']);
        [$from, $until] = $this->period($r);

        return response()->json($this->skillReports->classroom(IdentityContext::from($r), $r->route('classroom'), $validated['subject_id'], $from, $until));
    }

    public function child(Request $r): JsonResponse
    {
        [$from, $until] = $this->period($r);

        return response()->json($this->skillReports->child(IdentityContext::from($r), $r->route('student'), $from, $until));
    }

    public function report(Request $r): JsonResponse
    {
        $actor = IdentityContext::from($r);
        $a = $this->assignments->staffAssignment($actor, $r->route('assignment'));
        $sessions = DB::table('game_sessions as s')->join('student_profiles as p', 'p.id', '=', 's.student_id')->where('s.school_id', $actor->school())->where('p.school_id', $actor->school())->where('s.assignment_id', $a->id)->where('s.state', 'completed')
            ->select('s.id', 's.student_id', 'p.display_name', 's.stage_id', 's.attempt', 's.completed_at', 's.accuracy_bp', 's.speed_bp', 's.educational_bp', 's.game_score', 's.stage_success')->orderByDesc('s.completed_at')->paginate(50);

        return response()->json($sessions);
    }

    public function skills(Request $r): JsonResponse
    {
        $actor = IdentityContext::from($r);
        $a = $this->assignments->staffAssignment($actor, $r->route('assignment'));

        return response()->json(DB::table('skill_evidence as e')->join('game_sessions as s', 's.id', '=', 'e.session_id')->join('skill_versions as v', 'v.id', '=', 'e.skill_version_id')
            ->where('e.school_id', $actor->school())->where('s.school_id', $actor->school())->where('s.assignment_id', $a->id)
            ->select('e.student_id', 'e.skill_version_id', 'v.title')->selectRaw('COUNT(*) AS evidence_count, COUNT(DISTINCT e.session_id) AS session_count, SUM(e.weight_bp * e.correct) AS correct_weight, SUM(e.weight_bp) AS total_weight')
            ->groupBy('e.student_id', 'e.skill_version_id', 'v.title')->orderBy('e.student_id')->orderBy('e.skill_version_id')->paginate(50));
    }

    public function mastery(Request $r): JsonResponse
    {
        $actor = IdentityContext::from($r);
        $a = $this->assignments->staffAssignment($actor, $r->route('assignment'));
        $student = $r->route('student');
        abort_unless(DB::table('game_recipients')->where('school_id', $actor->school())->where('assignment_id', $a->id)->where('student_id', $student)->exists(), 404);
        $ids = DB::table('game_stages as gs')->join('game_stage_questions as q', 'q.stage_id', '=', 'gs.id')->join('question_version_skills as s', 's.question_version_id', '=', 'q.question_version_id')->where('gs.game_version_id', $a->game_version_id)->distinct()->pluck('s.skill_version_id')->all();
        foreach (DB::table('game_stages')->where('game_version_id', $a->game_version_id)->pluck('rules_json') as $json) {
            $rules = json_decode($json, true);
            if (isset($rules['generator'])) {
                $ids = array_merge($ids, array_column((new Arithmetic)->candidates($rules['generator']), 'skill_version_id'));
            }
        }
        $ids = array_values(array_unique($ids));
        $states = array_values($this->mastery->summarize($actor->school(), $student, $ids));

        return response()->json(['policy_version' => 1, 'skills' => $states]);
    }
}
