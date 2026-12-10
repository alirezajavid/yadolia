<?php

declare(strict_types=1);

namespace App\Modules\Review\Application;

use App\Modules\Assessment\Application\Mastery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ReviewScheduler
{
    public const INTERVALS = [1, 3, 7, 14, 30];

    public function __construct(private Mastery $mastery) {}

    public function onCompletion(object $session, array $items, array $intervals = self::INTERVALS): void
    {
        $observations = [];
        foreach ($items as $item) {
            foreach (json_decode($item->skills_json, true) as $skill) {
                $id = $skill['skill_version_id'];
                $observations[$id] = ($observations[$id] ?? true) && (bool) $item->correct;
            }
        }
        $states = $this->mastery->summarize($session->school_id, $session->student_id, array_keys($observations));
        foreach ($observations as $id => $correct) {
            $key = ['school_id' => $session->school_id, 'student_id' => $session->student_id, 'skill_version_id' => $id];
            $row = DB::table('skill_review_schedules')->where($key)->lockForUpdate()->first();
            if (! $row) {
                if ($states[$id]['state'] === 'mastered') {
                    DB::table('skill_review_schedules')->insert([...$key, 'interval_index' => 0, 'due_at' => now()->addDays($intervals[0]), 'last_reviewed_at' => now(), 'needs_review_practice' => false]);
                }

                continue;
            }
            if (! $correct) {
                DB::table('skill_review_schedules')->where($key)->update(['interval_index' => 0, 'due_at' => now()->addDays($intervals[0]), 'last_reviewed_at' => now(), 'needs_review_practice' => true]);

                continue;
            }
            if ($row->needs_review_practice) {
                // One correct answer after a failure does not certify review. A complete valid session may clear the flag;
                // mastery evidence still requires enough distinct sessions.
                if (Carbon::parse($row->due_at) <= now()) {
                    DB::table('skill_review_schedules')->where($key)->update(['interval_index' => 0, 'due_at' => now()->addDays($intervals[0]), 'last_reviewed_at' => now(), 'needs_review_practice' => false]);
                }
            } elseif (Carbon::parse($row->due_at) <= now()) {
                $i = min(count($intervals) - 1, $row->interval_index + 1);
                DB::table('skill_review_schedules')->where($key)->update(['interval_index' => $i, 'due_at' => now()->addDays($intervals[$i]), 'last_reviewed_at' => now(), 'needs_review_practice' => false]);
            }
        }
    }
}
