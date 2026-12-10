<?php

declare(strict_types=1);

namespace App\Modules\Game\Domain;

final class TrueFalse implements AnswerEngine
{
    public function key(): string
    {
        return 'true_false';
    }

    public function isValidQuestion(array $prompt, array $answerSpec): bool
    {
        return array_keys($prompt) === ['text'] && array_keys($answerSpec) === ['value'] && is_bool($answerSpec['value'] ?? null) && ! isset($prompt['options']);
    }

    public function grade(array $answerSpec, array $submitted): bool
    {
        return is_bool($submitted['value'] ?? null) && is_bool($answerSpec['value'] ?? null) && $submitted['value'] === $answerSpec['value'];
    }
}
