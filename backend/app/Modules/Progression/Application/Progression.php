<?php

declare(strict_types=1);

namespace App\Modules\Progression\Application;

use App\Modules\Assessment\Application\Mastery;
use App\Modules\Game\Domain\Arithmetic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class Progression
{
    public function __construct(private ?Mastery $mastery = null) {}

    public function successful(array $result, array $rules): bool
    {
        return $result['accuracy_bp'] !== null && $result['accuracy_bp'] >= $rules['min_accuracy'] * 100
            && ($rules['min_educational_score'] === null || ($result['educational_bp'] !== null && $result['educational_bp'] >= $rules['min_educational_score'] * 100));
    }

    public function apply(object $session, object $stage, array $rules): bool
    {
        $successes = DB::table('game_sessions')->where('school_id', $session->school_id)->where('assignment_id', $session->assignment_id)->where('student_id', $session->student_id)->where('stage_id', $session->stage_id)->where('state', 'completed')->where('stage_success', true)->orderBy('completed_at')->pluck('completed_at');
        $count = 0;
        $last = null;
        foreach ($successes as $date) {
            $at = Carbon::parse($date);
            if ($last === null || $last->diffInSeconds($at) >= ($rules['min_gap_seconds'] ?? 0)) {
                $count++;
                $last = $at;
            }
        }
        if ($rules['teacher_approval'] ?? false) {
            return false;
        }
        if ($rules['require_all_mastered'] ?? false) {
            $ids = DB::table('game_stage_questions as q')->join('question_version_skills as s', 's.question_version_id', '=', 'q.question_version_id')->where('q.stage_id', $stage->id)->distinct()->pluck('s.skill_version_id')->all();
            if (isset($rules['generator'])) {
                $ids = array_values(array_unique(array_column((new Arithmetic)->candidates($rules['generator']), 'skill_version_id')));
            }
            $states = ($this->mastery ?? new Mastery)->summarize($session->school_id, $session->student_id, $ids);
            if (! $states || array_filter($states, fn ($s) => $s['state'] !== 'mastered')) {
                return false;
            }
        }
        if ($count < $rules['successes_required']) {
            return false;
        }
        $progress = DB::table('game_stage_progress')->where('school_id', $session->school_id)->where('assignment_id', $session->assignment_id)->where('student_id', $session->student_id)->where('stage_id', $session->stage_id);
        if ($progress->whereNull('passed_at')->update(['passed_at' => now()]) === 0) {
            return true;
        }
        $next = DB::table('game_stages')->where('game_version_id', $stage->game_version_id)->where('position', $stage->position + 1)->first();
        if ($next) {
            DB::table('game_stage_progress')->insertOrIgnore(['school_id' => $session->school_id, 'assignment_id' => $session->assignment_id, 'student_id' => $session->student_id, 'stage_id' => $next->id, 'unlocked_at' => now()]);
        }

        return true;
    }
}
