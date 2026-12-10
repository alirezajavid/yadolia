<?php

declare(strict_types=1);

namespace App\Modules\Game\Domain;

use InvalidArgumentException;

/** Shared contract for ordering, one-to-one matching and many-to-one classification. */
final class StructuredAnswer implements AnswerEngine
{
    public function __construct(private string $kind)
    {
        if (! in_array($kind, ['sequencing', 'matching', 'classification'], true)) {
            throw new InvalidArgumentException('Unsupported structured engine');
        }
    }

    public function key(): string
    {
        return $this->kind;
    }

    private function ids(mixed $options): ?array
    {
        if (! is_array($options) || ! array_is_list($options) || count($options) < 2 || count($options) > 10) {
            return null;
        }
        $ids = [];
        foreach ($options as $option) {
            if (! is_array($option) || count($option) !== 2 || ! is_string($option['id'] ?? null)
                || ! preg_match('/^[A-Za-z0-9_-]{1,60}$/', $option['id']) || ! is_string($option['text'] ?? null)
                || trim($option['text']) === '' || mb_strlen($option['text']) > 1000) {
                return null;
            }
            $ids[] = $option['id'];
        }

        return count(array_unique($ids)) === count($ids) ? $ids : null;
    }

    private function mapping(mixed $pairs): ?array
    {
        if (! is_array($pairs) || ! array_is_list($pairs) || count($pairs) > 10) {
            return null;
        }
        $mapping = [];
        foreach ($pairs as $pair) {
            if (! is_array($pair) || count($pair) !== 2 || ! is_string($pair['itemId'] ?? null)
                || ! is_string($pair['optionId'] ?? null) || isset($mapping[$pair['itemId']])) {
                return null;
            }
            $mapping[$pair['itemId']] = $pair['optionId'];
        }
        ksort($mapping, SORT_STRING);

        return $mapping;
    }

    public function isValidQuestion(array $prompt, array $answerSpec): bool
    {
        $options = $this->ids($prompt['options'] ?? null);
        if (! $options) {
            return false;
        }
        if ($this->kind === 'sequencing') {
            if (count($prompt) !== 2 || array_keys($answerSpec) !== ['optionIds']) {
                return false;
            }
            $ordered = $answerSpec['optionIds'];

            return is_array($ordered) && array_is_list($ordered) && count($ordered) === count($options)
                && count(array_filter($ordered, fn ($id) => is_string($id) && in_array($id, $options, true))) === count($options)
                && count(array_unique($ordered)) === count($options);
        }
        $items = $this->ids($prompt['items'] ?? null);
        if (! $items || count($prompt) !== 3 || array_keys($answerSpec) !== ['pairs']) {
            return false;
        }
        $mapping = $this->mapping($answerSpec['pairs']);
        if ($mapping === null || count($mapping) !== count($items)
            || array_diff($items, array_map('strval', array_keys($mapping))) || array_diff(array_values($mapping), $options)) {
            return false;
        }

        return $this->kind === 'classification' || (count($items) === count($options) && count(array_unique($mapping)) === count($items));
    }

    public function grade(array $answerSpec, array $submitted): bool
    {
        if ($this->kind === 'sequencing') {
            return isset($answerSpec['optionIds'], $submitted['optionIds']) && $answerSpec['optionIds'] === $submitted['optionIds'];
        }
        $expected = $this->mapping($answerSpec['pairs'] ?? null);
        $given = $this->mapping($submitted['pairs'] ?? null);

        return $expected !== null && $expected === $given;
    }
}
