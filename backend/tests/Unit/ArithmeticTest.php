<?php

use App\Modules\Game\Domain\Arithmetic;

it('keeps canonical concepts and distinct ordered variants', function () {
    $engine = new Arithmetic;
    $config = ['operation' => 'multiply', 'a_min' => 7, 'a_max' => 8, 'b_min' => 7, 'b_max' => 8, 'skill_version_id' => 'skill'];
    $items = $engine->candidates($config);
    expect($items)->toHaveCount(4);
    expect($items[1]['concept_key'])->toBe($items[2]['concept_key']);
    expect($items[1]['variant_key'])->not->toBe($items[2]['variant_key']);
    expect($engine->grade(['value' => 56], ['value' => 56]))->toBeTrue();
    expect($engine->grade(['value' => 56], ['value' => '56']))->toBeFalse();
    expect($engine->candidates([...$config, 'a_max' => 999]))->toBeEmpty();
});

it('generates division with and without remainders without zero divisors', function () {
    $engine = new Arithmetic;
    $config = ['operation' => 'divide', 'a_min' => 7, 'a_max' => 8, 'b_min' => 0, 'b_max' => 2, 'skill_version_id' => 'skill'];
    foreach ($engine->candidates([...$config, 'remainder' => 'nonzero']) as $item) {
        expect($item['prompt']['b'])->toBeGreaterThan(0);
        expect($item['answer_spec']['remainder'])->toBeGreaterThan(0);
    }
    foreach ($engine->candidates([...$config, 'remainder' => 'zero']) as $item) {
        expect($item['prompt']['b'])->toBeGreaterThan(0);
        expect($item['answer_spec']['remainder'])->toBe(0);
    }
});
