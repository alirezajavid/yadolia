<?php

use App\Modules\Analytics\Application\SkillReports;

it('distinguishes insufficient evidence from accuracy and speed combinations', function () {
    $reports = new SkillReports;
    expect($reports->state(4, 2, 10000, 4, 10000))->toBe('insufficient_data');
    expect($reports->state(10, 3, 9000, 2, null))->toBe('accurate_speed_unknown');
    expect($reports->state(10, 3, 9000, 5, 8000))->toBe('accurate_fast');
    expect($reports->state(10, 3, 9000, 5, 5000))->toBe('accurate_slow');
    expect($reports->state(10, 3, 6000, 5, 9000))->toBe('fast_needs_accuracy');
    expect($reports->state(10, 3, 6000, 5, 5000))->toBe('needs_practice');
});
