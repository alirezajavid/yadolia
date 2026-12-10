<?php

declare(strict_types=1);

namespace App\Modules\Game\Domain;

final class FillInBlank implements AnswerEngine
{
    public function key(): string
    {
        return 'fill_in_blank';
    }

    private function normalize(string $text): string
    {
        return trim(strtr($text, ['ي' => 'ی', 'ك' => 'ک', '٠' => '۰', '١' => '۱', '٢' => '۲', '٣' => '۳', '٤' => '۴', '٥' => '۵', '٦' => '۶', '٧' => '۷', '٨' => '۸', '٩' => '۹', '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']));
    }

    public function isValidQuestion(array $prompt, array $answerSpec): bool
    {
        return array_keys($prompt) === ['text'] && array_keys($answerSpec) === ['text']
            && is_string($answerSpec['text']) && mb_strlen($answerSpec['text']) <= 500 && $this->normalize($answerSpec['text']) !== '';
    }

    public function grade(array $answerSpec, array $submitted): bool
    {
        return is_string($answerSpec['text'] ?? null) && is_string($submitted['text'] ?? null)
            && $this->normalize($answerSpec['text']) === $this->normalize($submitted['text']);
    }
}
