<?php

declare(strict_types=1);

namespace App\Modules\Game\Domain;

interface AnswerEngine
{
    public function key(): string;

    public function isValidQuestion(array $prompt, array $answerSpec): bool;

    public function grade(array $answerSpec, array $submitted): bool;
}
