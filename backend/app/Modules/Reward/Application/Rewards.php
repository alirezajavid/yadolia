<?php

declare(strict_types=1);

namespace App\Modules\Reward\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Rewards
{
    public const DEFAULT_PROFILE = ['enabled' => true, 'stars' => 1, 'coins' => 5];

    /** Caller holds the school entitlement lock and the session transaction. */
    public function grant(object $session, array $profile): void
    {
        if (! ($profile['enabled'] ?? true)) {
            return;
        }
        DB::table('reward_grants')->insertOrIgnore(['id' => (string) Str::ulid(), 'school_id' => $session->school_id, 'student_id' => $session->student_id,
            'assignment_id' => $session->assignment_id, 'stage_id' => $session->stage_id, 'session_id' => $session->id,
            'stars' => $profile['stars'] ?? 1, 'coins' => $profile['coins'] ?? 5, 'policy_version' => 1, 'created_at' => now()]);
    }

    public function forSession(object $session): ?array
    {
        $grant = DB::table('reward_grants')->where('school_id', $session->school_id)->where('student_id', $session->student_id)->where('session_id', $session->id)->first(['stars', 'coins']);

        return $grant ? ['stars' => (int) $grant->stars, 'coins' => (int) $grant->coins] : null;
    }

    public function summary(string $school, string $student): array
    {
        $totals = DB::table('reward_grants')->where('school_id', $school)->where('student_id', $student)
            ->selectRaw('COUNT(*) AS stages, COALESCE(SUM(stars), 0) AS stars, COALESCE(SUM(coins), 0) AS coins')->first();
        $stages = (int) $totals->stages;
        $badges = [];
        foreach ([1 => 'first_step', 5 => 'five_steps', 20 => 'twenty_steps'] as $min => $name) {
            if ($stages >= $min) {
                $badges[] = $name;
            }
        }

        return ['stars' => (int) $totals->stars, 'coins' => (int) $totals->coins, 'completed_rewarded_stages' => $stages, 'badges' => $badges];
    }
}
