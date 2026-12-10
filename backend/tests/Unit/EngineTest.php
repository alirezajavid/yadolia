<?php

declare(strict_types=1);

use App\Modules\Game\Domain\EngineRegistry;

it('grades single and multiple choices by option identity not order', function (): void {
    $engine = (new EngineRegistry)->get('multiple_choice');
    $prompt = ['text' => 'Question', 'options' => [['id' => 'a', 'text' => 'A'], ['id' => 'b', 'text' => 'B'], ['id' => 'c', 'text' => 'C']]];
    $correct = ['optionIds' => ['b', 'a']];
    expect($engine->isValidQuestion($prompt, $correct))->toBeTrue()
        ->and($engine->isValidQuestion($prompt, ['optionIds' => ['d']]))->toBeFalse()
        ->and($engine->grade($correct, ['optionIds' => ['a', 'b']]))->toBeTrue()
        ->and($engine->grade($correct, ['optionIds' => ['a', 'a', 'b']]))->toBeFalse()
        ->and($engine->grade($correct, ['optionIds' => ['a']]))->toBeFalse();
});
it('strictly validates true or false without coercion', function (): void {
    $engine = (new EngineRegistry)->get('true_false');
    expect($engine->isValidQuestion(['text' => 'Test'], ['value' => false]))->toBeTrue()
        ->and($engine->grade(['value' => false], ['value' => false]))->toBeTrue()
        ->and($engine->grade(['value' => false], ['value' => 0]))->toBeFalse()
        ->and($engine->isValidQuestion(['text' => 'Test'], ['value' => 'false']))->toBeFalse();
});
