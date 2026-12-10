<?php

declare(strict_types=1);

namespace App\Modules\Game\Domain;

use InvalidArgumentException;

final class EngineRegistry
{
    /** @var array<string,AnswerEngine> */
    private array $engines = [];

    public function __construct()
    {
        foreach ([new MultipleChoice, new TrueFalse, new Arithmetic, new FillInBlank, new StructuredAnswer('sequencing'), new StructuredAnswer('matching'), new StructuredAnswer('classification')] as $engine) {
            $this->engines[$engine->key()] = $engine;
        }
    }

    public function get(string $key): AnswerEngine
    {
        return $this->engines[$key] ?? throw new InvalidArgumentException('Unsupported engine');
    }

    public function keys(): array
    {
        return array_keys($this->engines);
    }
}
