<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Http;

use App\Modules\Assignment\Application\AssignmentService;
use App\Shared\Auth\IdentityContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReportController
{
    public function __construct(private AssignmentService $assignments) {}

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
}
