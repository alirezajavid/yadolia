<?php

declare(strict_types=1);

namespace App\Modules\Adaptive\Application;

use App\Modules\Assessment\Application\Mastery;
use Illuminate\Support\Facades\DB;

final class AdaptiveSelection
{
    public function __construct(private Mastery $mastery) {}

    public function choose(string $school, string $student, array $questions, int $count, ?array $config): array
    {
        shuffle($questions);
        if (! ($config['enabled'] ?? false)) {
            return array_slice($questions, 0, $count);
        }
        $links = DB::table('question_version_skills')->whereIn('question_version_id', array_column($questions, 'id'))->get()->groupBy('question_version_id');
        $ids = $links->flatten(1)->pluck('skill_version_id')->unique()->all();
        $states = $this->mastery->summarize($school, $student, $ids);
        $buckets = ['weak' => [], 'consolidating' => [], 'review' => []];
        foreach ($questions as $question) {
            $related = $links->get($question->id, collect())->pluck('skill_version_id')->all();
            $tags = array_map(fn ($id) => $states[$id]['state'] ?? 'insufficient_data', $related);
            $bucket = in_array('needs_practice', $tags, true) ? 'weak' : (in_array('insufficient_data', $tags, true) || in_array('consolidating', $tags, true) ? 'consolidating' : 'review');
            $due = (bool) array_filter($related, fn ($id) => $states[$id]['due_review'] ?? false);
            if ($due && $bucket === 'review') {
                array_unshift($buckets[$bucket], $question);
            } else {
                $buckets[$bucket][] = $question;
            }
        }
        $selected = [];
        foreach (['weak', 'consolidating', 'review'] as $bucket) {
            $n = (int) floor($count * $config[$bucket] / 100);
            $selected = array_merge($selected, array_splice($buckets[$bucket], 0, $n));
        }
        foreach (['weak', 'consolidating', 'review'] as $bucket) {
            $selected = array_merge($selected, array_splice($buckets[$bucket], 0, max(0, $count - count($selected))));
        }
        shuffle($selected);

        return $selected;
    }
}
