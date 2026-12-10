<?php

declare(strict_types=1);

namespace App\Modules\Assessment\Application;

final class Assessment
{
    /** Integer basis points; speed never rewards wrong answers. Null speed denotes insufficient timing evidence. */
    public function calculate(array $items, array $profile): array
    {
        $n = count($items);
        $correct = 0;
        $timedCorrect = 0;
        $speedSum = 0;
        $speedCount = 0;
        foreach ($items as $item) {
            if ($item->correct) {
                $correct++;
                if ($item->timing_valid && $item->active_ms !== null && $item->expected_time_ms > 0) {
                    $timedCorrect++;
                    $speedCount++;
                    $speedSum += min(10000, (int) round(10000 * $item->expected_time_ms / max(1, $item->active_ms)));
                }
            } else {
                $speedCount++;
            }
        }
        $accuracy = $n ? (int) round(10000 * $correct / $n) : null;
        $speed = $timedCorrect > 0 && $speedCount >= ceil($n * 0.8) ? (int) round($speedSum / $speedCount) : null;
        $educational = $accuracy === null ? null : ($correct === 0 ? 0 : ($profile['speed_weight'] === 0 ? $accuracy : ($speed === null ? null : (int) round(($accuracy * $profile['accuracy_weight'] + $speed * $profile['speed_weight']) / 100))));
        if ($profile['mode'] === 'free_play') {
            $accuracy = $speed = $educational = null;
        }

        return ['accuracy_bp' => $accuracy, 'speed_bp' => $speed, 'educational_bp' => $educational, 'game_score' => $n];
    }
}
