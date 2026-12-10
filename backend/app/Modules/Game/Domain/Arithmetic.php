<?php

declare(strict_types=1);

namespace App\Modules\Game\Domain;

final class Arithmetic implements AnswerEngine
{
    public function key(): string
    {
        return 'arithmetic';
    }

    public function isValidQuestion(array $prompt, array $answerSpec): bool
    {
        if (($prompt['operation'] ?? null) === 'divide') {
            return count($answerSpec) === 2 && is_int($answerSpec['quotient'] ?? null) && is_int($answerSpec['remainder'] ?? null) && $answerSpec['quotient'] >= 0 && $answerSpec['remainder'] >= 0;
        }

        return count($answerSpec) === 1 && is_int($answerSpec['value'] ?? null);
    }

    public function grade(array $answerSpec, array $submitted): bool
    {
        ksort($answerSpec);
        ksort($submitted);

        return $answerSpec === $submitted;
    }

    public function candidates(array $config): array
    {
        $op = $config['operation'];
        $out = [];
        if ($config['a_min'] > $config['a_max'] || $config['b_min'] > $config['b_max'] || $config['a_max'] - $config['a_min'] > 99 || $config['b_max'] - $config['b_min'] > 99) {
            return [];
        }
        for ($a = (int) $config['a_min']; $a <= $config['a_max']; $a++) {
            for ($b = (int) $config['b_min']; $b <= $config['b_max']; $b++) {
                if ($op === 'divide') {
                    if ($a < 0 || $b <= 0) {
                        continue;
                    }
                    $r = $a % $b;
                    if (($config['remainder'] ?? 'any') === 'zero' && $r !== 0) {
                        continue;
                    }if (($config['remainder'] ?? 'any') === 'nonzero' && $r === 0) {
                        continue;
                    }
                    $answer = ['quotient' => intdiv($a, $b), 'remainder' => $r];
                } else {
                    $value = match ($op) {
                        'add' => $a + $b,'subtract' => $a - $b,'multiply' => $a * $b,default => null
                    };
                    if ($value === null || ($value < 0 && ! ($config['allow_negative'] ?? false))) {
                        continue;
                    }
                    $answer = ['value' => $value];
                }
                $canonical = in_array($op, ['add', 'multiply'], true) ? [min($a, $b), max($a, $b)] : [$a, $b];
                $concept = 'arithmetic/'.$op.'/'.$canonical[0].'/'.$canonical[1];
                $variant = 'arithmetic/'.$op.'/'.$a.'/'.$b;
                $symbol = match ($op) {
                    'add' => '+','subtract' => '−','multiply' => '×','divide' => '÷'
                };
                $out[] = ['prompt' => ['text' => "$a $symbol $b = ؟", 'operation' => $op, 'a' => $a, 'b' => $b], 'answer_spec' => $answer, 'concept_key' => $concept, 'variant_key' => $variant, 'skill_version_id' => $config['concept_skills'][$concept] ?? $config['skill_version_id']];
            }
        }

        return $out;
    }
}
