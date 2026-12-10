<?php

declare(strict_types=1);

use App\Modules\Assessment\Application\Assessment;
use App\Modules\Progression\Application\Progression;

it('separates educational and motivational scores and never rewards fast guesses', function (): void {
    $service = new Assessment;
    $profile = ['mode' => 'explicit', 'accuracy_weight' => 60, 'speed_weight' => 40];
    $item = fn (bool $correct, int $elapsed, bool $valid = true) => (object) ['correct' => $correct, 'active_ms' => $elapsed, 'expected_time_ms' => 1000, 'timing_valid' => $valid];
    expect($service->calculate([$item(false, 1), $item(false, 1)], $profile))->toBe(['accuracy_bp' => 0, 'speed_bp' => null, 'educational_bp' => 0, 'game_score' => 2]);
    expect($service->calculate([$item(true, 1000), $item(false, 1)], $profile))->toBe(['accuracy_bp' => 5000, 'speed_bp' => 5000, 'educational_bp' => 5000, 'game_score' => 2]);
    expect($service->calculate([$item(true, 1000, false)], $profile))->toBe(['accuracy_bp' => 10000, 'speed_bp' => null, 'educational_bp' => null, 'game_score' => 1]);
    expect($service->calculate([$item(true, 1000)], [...$profile, 'mode' => 'free_play']))->toBe(['accuracy_bp' => null, 'speed_bp' => null, 'educational_bp' => null, 'game_score' => 1]);
    expect((new Progression)->successful(['accuracy_bp' => 10000, 'educational_bp' => null], ['min_accuracy' => 90, 'min_educational_score' => 80]))->toBeFalse();
});
