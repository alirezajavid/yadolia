<?php

use App\Modules\Game\Domain\EngineRegistry;

it('normalizes Persian variants without changing punctuation', function () {
    $engine = (new EngineRegistry)->get('fill_in_blank');
    expect($engine->isValidQuestion(['text' => 'جای خالی'], ['text' => 'کیک ۷']))->toBeTrue();
    expect($engine->grade(['text' => 'کیک ۷'], ['text' => ' كيك 7 ']))->toBeTrue();
    expect($engine->grade(['text' => 'کیک!'], ['text' => 'کیک']))->toBeFalse();
});

it('requires valid unique item identifiers and grades exact ordering and matching', function () {
    $registry = new EngineRegistry;
    $options = [['id' => 'a', 'text' => 'A'], ['id' => 'b', 'text' => 'B']];
    $items = [['id' => 'x', 'text' => 'X'], ['id' => 'y', 'text' => 'Y']];
    $sequencing = $registry->get('sequencing');
    $ordered = ['optionIds' => ['a', 'b']];
    expect($sequencing->isValidQuestion(['text' => 'Sort', 'options' => $options], $ordered))->toBeTrue();
    expect($sequencing->isValidQuestion(['text' => 'Sort', 'options' => $options], ['optionIds' => ['a', 'a']]))->toBeFalse();
    expect($sequencing->grade($ordered, ['optionIds' => ['b', 'a']]))->toBeFalse();
    $prompt = ['text' => 'Match', 'items' => $items, 'options' => $options];
    $map = ['pairs' => [['itemId' => 'x', 'optionId' => 'a'], ['itemId' => 'y', 'optionId' => 'b']]];
    $repeated = ['pairs' => [['itemId' => 'x', 'optionId' => 'a'], ['itemId' => 'y', 'optionId' => 'a']]];
    expect($registry->get('matching')->isValidQuestion($prompt, $map))->toBeTrue();
    expect($registry->get('matching')->grade($map, ['pairs' => array_reverse($map['pairs'])]))->toBeTrue();
    expect($registry->get('matching')->isValidQuestion($prompt, $repeated))->toBeFalse();
    expect($registry->get('classification')->isValidQuestion($prompt, $repeated))->toBeTrue();
    expect($registry->get('classification')->grade($map, $repeated))->toBeFalse();
});
