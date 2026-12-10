<?php

declare(strict_types=1);

namespace App\Modules\Game\Domain;

final class MultipleChoice implements AnswerEngine
{
    public function key(): string
    {
        return 'multiple_choice';
    }

    public function isValidQuestion(array $prompt, array $answerSpec): bool
    {
        if (count($prompt) !== 2 || array_keys($answerSpec) !== ['optionIds']) {
            return false;
        }
        $options = $prompt['options'] ?? null;
        $correct = $answerSpec['optionIds'] ?? null;
        if (! is_array($options) || ! array_is_list($options) || count($options) < 2 || count($options) > 10 || ! is_array($correct) || ! array_is_list($correct) || count($correct) < 1) {
            return false;
        }
        $ids = [];
        foreach ($options as $option) {
            if (! is_array($option) || ! is_string($option['id'] ?? null) || ! preg_match('/^[a-zA-Z0-9_-]{1,60}$/', $option['id']) || ! is_string($option['text'] ?? null) || trim($option['text']) === '' || mb_strlen($option['text']) > 1000) {
                return false;
            }
            $ids[] = $option['id'];
        }
        foreach ($correct as $id) {
            if (! is_string($id) || ! in_array($id, $ids, true)) {
                return false;
            }
        }

        return count(array_unique($ids)) === count($ids) && count(array_unique($correct)) === count($correct);
    }

    public function grade(array $answerSpec, array $submitted): bool
    {
        $selected = $submitted['optionIds'] ?? null;
        $correct = $answerSpec['optionIds'] ?? [];
        if (! is_array($selected) || ! array_is_list($selected)) {
            return false;
        }
        foreach ($selected as $id) {
            if (! is_string($id)) {
                return false;
            }
        }
        if (count(array_unique($selected)) !== count($selected)) {
            return false;
        }
        sort($selected, SORT_STRING);
        sort($correct, SORT_STRING);

        return count($correct) > 0 && $selected === $correct;
    }
}
