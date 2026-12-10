<?php

declare(strict_types=1);

namespace App\Modules\Assessment\Application;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class Mastery
{
    public const POLICY = ['min_evidence' => 10, 'min_sessions' => 3, 'min_session_gap_seconds' => 3600, 'needs_practice_below' => 8000, 'mastered_at' => 9000];

    public function summarize(string $school, string $student, array $skillIds): array
    {
        if (! $skillIds) {
            return [];
        }
        $evidence = DB::table('skill_evidence as e')->join('game_sessions as s', 's.id', '=', 'e.session_id')
            ->where('e.school_id', $school)->where('s.school_id', $school)->where('e.student_id', $student)->where('e.observed_at', '>=', now()->subDays(90))
            ->whereIn('e.skill_version_id', $skillIds)->where('s.state', 'completed')
            ->select('e.skill_version_id', 'e.session_id', 'e.weight_bp', 'e.correct', 'e.active_ms', 'e.observed_at', 's.completed_at')->orderBy('s.completed_at')->get()->groupBy('skill_version_id');
        $schedules = DB::table('skill_review_schedules')->where('school_id', $school)->where('student_id', $student)->whereIn('skill_version_id', $skillIds)->get()->keyBy('skill_version_id');
        $out = [];
        foreach (array_unique($skillIds) as $skill) {
            $rows = $evidence->get($skill, collect());
            $total = 0;
            $correct = 0;
            $sessionTimes = [];
            foreach ($rows as $row) {
                $weight = $row->weight_bp * (Carbon::parse($row->observed_at) >= now()->subDays(30) ? 2 : 1);
                $total += $weight;
                if ($row->correct) {
                    $correct += $weight;
                }$sessionTimes[$row->session_id] = $row->completed_at;
            }
            $times = array_values($sessionTimes);
            sort($times);
            $separated = 0;
            $last = null;
            foreach ($times as $time) {
                $at = Carbon::parse($time);
                if ($last === null || $last->diffInSeconds($at) >= self::POLICY['min_session_gap_seconds']) {
                    $separated++;
                    $last = $at;
                }
            }
            $accuracy = $total ? (int) round($correct * 10000 / $total) : null;
            $state = 'insufficient_data';
            if (count($rows) >= self::POLICY['min_evidence'] && count($sessionTimes) >= self::POLICY['min_sessions']) {
                $state = $accuracy < self::POLICY['needs_practice_below'] ? 'needs_practice' : ($accuracy >= self::POLICY['mastered_at'] && $separated >= self::POLICY['min_sessions'] ? 'mastered' : 'consolidating');
            }
            $schedule = $schedules->get($skill);
            if ($schedule && $schedule->needs_review_practice && $state === 'mastered') {
                $state = 'needs_practice';
            }
            $out[$skill] = ['skill_version_id' => $skill, 'state' => $state, 'accuracy_bp' => $accuracy, 'evidence_count' => count($rows), 'session_count' => count($sessionTimes), 'separated_sessions' => $separated, 'due_review' => $schedule && Carbon::parse($schedule->due_at) <= now(), 'next_review_at' => $schedule?->due_at];
        }

        return $out;
    }
}
