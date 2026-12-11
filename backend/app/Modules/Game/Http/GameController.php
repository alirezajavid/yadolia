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
        $rules = ['title' => 'required|string|max:120', 'description' => 'nullable|string|max:3000', 'subject_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/', 'theme' => 'required|in:simple,space,forest',
            'assessment' => 'required|array:mode,accuracy_weight,speed_weight,purpose,adaptive,review_intervals', 'assessment.mode' => 'required|in:free_play,explicit,embedded',
            'assessment.accuracy_weight' => 'required|integer|min:1|max:100', 'assessment.speed_weight' => 'required|integer|min:0|max:99',
            'stages' => 'required|array|min:1|max:30', 'stages.*' => 'required|array:title,question_version_ids,question_count,min_accuracy,min_educational_score,successes_required,min_gap_seconds,require_all_mastered,teacher_approval,generator',
            'stages.*.title' => 'required|string|max:120', 'stages.*.question_version_ids' => 'present|array|max:200', 'stages.*.question_version_ids.*' => 'required|string|regex:/^[1-9][0-9]{0,18}$/',
            'stages.*.question_count' => 'required|integer|min:1|max:100', 'stages.*.min_accuracy' => 'required|integer|min:1|max:100',
            'stages.*.min_educational_score' => 'present|nullable|integer|min:1|max:100', 'stages.*.successes_required' => 'required|integer|min:1|max:20', 'stages.*.min_gap_seconds' => 'required|integer|min:0|max:2592000'];
        $rules += ['assessment.purpose' => 'nullable|in:practice,diagnostic,placement,review', 'assessment.adaptive' => 'nullable|array:enabled,weak,consolidating,review',
            'assessment.adaptive.enabled' => 'required_with:assessment.adaptive|boolean', 'assessment.adaptive.weak' => 'required_with:assessment.adaptive|integer|min:0|max:100',
            'assessment.adaptive.consolidating' => 'required_with:assessment.adaptive|integer|min:0|max:100', 'assessment.adaptive.review' => 'required_with:assessment.adaptive|integer|min:0|max:100',
            'assessment.review_intervals' => 'nullable|array|min:1|max:12', 'assessment.review_intervals.*' => 'integer|min:1|max:365',
            'stages.*.require_all_mastered' => 'nullable|boolean', 'stages.*.teacher_approval' => 'nullable|boolean'];
        $rules += ['stages.*.generator' => 'nullable|array:operation,a_min,a_max,b_min,b_max,remainder,allow_negative,difficulty,expected_time_ms,skill_version_id,concept_skills',
            'stages.*.generator.operation' => 'required_with:stages.*.generator|in:add,subtract,multiply,divide',
            'stages.*.generator.a_min' => 'required_with:stages.*.generator|integer|min:-9999|max:9999', 'stages.*.generator.a_max' => 'required_with:stages.*.generator|integer|min:-9999|max:9999',
            'stages.*.generator.b_min' => 'required_with:stages.*.generator|integer|min:-9999|max:9999', 'stages.*.generator.b_max' => 'required_with:stages.*.generator|integer|min:-9999|max:9999',
            'stages.*.generator.remainder' => 'nullable|in:any,zero,nonzero', 'stages.*.generator.allow_negative' => 'nullable|boolean', 'stages.*.generator.difficulty' => 'required_with:stages.*.generator|integer|min:1|max:5',
            'stages.*.generator.expected_time_ms' => 'nullable|integer|min:100|max:3600000', 'stages.*.generator.skill_version_id' => 'required_with:stages.*.generator|string|regex:/^[1-9][0-9]{0,18}$/',
            'stages.*.generator.concept_skills' => 'nullable|array|max:100', 'stages.*.generator.concept_skills.*' => 'string|regex:/^[1-9][0-9]{0,18}$/'];
        $rules += ['reward' => 'nullable|array:enabled,stars,coins', 'reward.enabled' => 'required_with:reward|boolean',
            'reward.stars' => 'required_with:reward|integer|min:0|max:3', 'reward.coins' => 'required_with:reward|integer|min:0|max:100'];
        if ($create) {
            $rules += ['scope' => 'required|in:global,private,school'];
        }
        $data = $r->validate($rules);
        foreach ($data['stages'] as $i => &$stage) {
            $stage['question_version_ids'] ??= [];
        }unset($stage);
        abort_unless(array_is_list($data['stages']), 422);
        if (isset($data['assessment']['adaptive'])) {
            $adaptive = $data['assessment']['adaptive'];
            abort_unless($adaptive['weak'] + $adaptive['consolidating'] + $adaptive['review'] === 100, 422);
        }
        if (isset($data['assessment']['review_intervals'])) {
            $intervals = $data['assessment']['review_intervals'];
            $sorted = $intervals;
            sort($sorted, SORT_NUMERIC);
            abort_unless(array_is_list($intervals) && $sorted === $intervals && count(array_unique($intervals)) === count($intervals), 422);
        }

        foreach ($data['stages'] as $s) {
            abort_unless(array_is_list($s['question_version_ids']), 422);
        }

        return $data;
    }

    public function contract(Request $r): JsonResponse
    {
        IdentityContext::from($r)->allow(Role::Admin, Role::Teacher, Role::Manager);
        $read = fn (string $name) => json_decode(file_get_contents(resource_path('contracts/'.$name)), true, 512, JSON_THROW_ON_ERROR);

        return response()->json(['game_schema' => $read('game-create-v1.schema.json'), 'engines' => [$read('multiple_choice-v1.json'), $read('true_false-v1.json'), $read('arithmetic-v1.json'), $read('fill_in_blank-v1.json'), $read('sequencing-v1.json'), $read('matching-v1.json'), $read('classification-v1.json')]]);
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

    public function deleteDraft(Request $r): JsonResponse
    {
        $this->games->deleteDraft(IdentityContext::from($r), $r->route('game'), $r->route('version'));

        return response()->json(['message' => 'پیش‌نویس حذف شد.']);
    }
}
