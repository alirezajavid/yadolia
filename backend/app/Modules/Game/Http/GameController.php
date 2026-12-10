<?php

declare(strict_types=1);

namespace App\Modules\Game\Http;

use App\Modules\Game\Application\GameCatalog;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GameController
{
    public function __construct(private GameCatalog $games) {}

    private function data(Request $r, bool $create): array
    {
        $rules = ['title' => 'required|string|max:120', 'description' => 'nullable|string|max:3000', 'subject_id' => 'required|ulid', 'theme' => 'required|in:simple,space,forest',
            'assessment' => 'required|array:mode,accuracy_weight,speed_weight', 'assessment.mode' => 'required|in:free_play,explicit,embedded',
            'assessment.accuracy_weight' => 'required|integer|min:1|max:100', 'assessment.speed_weight' => 'required|integer|min:0|max:99',
            'stages' => 'required|array|min:1|max:30', 'stages.*' => 'required|array:title,question_version_ids,question_count,min_accuracy,min_educational_score,successes_required,min_gap_seconds',
            'stages.*.title' => 'required|string|max:120', 'stages.*.question_version_ids' => 'required|array|min:1|max:200', 'stages.*.question_version_ids.*' => 'required|ulid',
            'stages.*.question_count' => 'required|integer|min:1|max:100', 'stages.*.min_accuracy' => 'required|integer|min:1|max:100',
            'stages.*.min_educational_score' => 'present|nullable|integer|min:1|max:100', 'stages.*.successes_required' => 'required|integer|min:1|max:20', 'stages.*.min_gap_seconds' => 'required|integer|min:0|max:2592000'];
        if ($create) {
            $rules += ['scope' => 'required|in:global,private,school'];
        }
        $data = $r->validate($rules);
        abort_unless(array_is_list($data['stages']), 422);
        foreach ($data['stages'] as $s) {
            abort_unless(array_is_list($s['question_version_ids']), 422);
        }

        return $data;
    }

    public function contract(Request $r): JsonResponse
    {
        IdentityContext::from($r)->allow(Role::Admin, Role::Teacher, Role::Manager);
        $read = fn (string $name) => json_decode(file_get_contents(resource_path('contracts/'.$name)), true, 512, JSON_THROW_ON_ERROR);

        return response()->json(['game_schema' => $read('game-create-v1.schema.json'), 'engines' => [$read('multiple_choice-v1.json'), $read('true_false-v1.json')]]);
    }

    public function index(Request $r): JsonResponse
    {
        return response()->json($this->games->index(IdentityContext::from($r)));
    }

    public function create(Request $r): JsonResponse
    {
        $actor = IdentityContext::from($r);
        $actor->allow(Role::Admin, Role::Teacher);

        return response()->json($this->games->create($actor, $this->data($r, true)), 201);
    }

    public function revise(Request $r): JsonResponse
    {
        $actor = IdentityContext::from($r);
        $actor->allow(Role::Admin, Role::Teacher);

        return response()->json(['id' => $this->games->revise($actor, $r->route('game'), $this->data($r, false))], 201);
    }

    public function publish(Request $r): JsonResponse
    {
        $this->games->publish(IdentityContext::from($r), $r->route('game'), $r->route('version'));

        return response()->json(['message' => 'بازی منتشر شد.']);
    }

    public function details(Request $r): JsonResponse
    {
        return response()->json($this->games->details(IdentityContext::from($r), $r->route('version')));
    }
}
