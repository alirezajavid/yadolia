<?php

declare(strict_types=1);

namespace App\Modules\QuestionBank\Http;

use App\Modules\QuestionBank\Application\QuestionService;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class QuestionController
{
    public function __construct(private QuestionService $questions) {}

    private function actor(Request $r): IdentityContext
    {
        $actor = IdentityContext::from($r);
        $actor->allow(Role::Admin, Role::Teacher);

        return $actor;
    }

    private function data(Request $r, bool $create): array
    {
        $rules = ['prompt' => 'required|array:text,options,items', 'prompt.text' => 'required|string|max:4000',
            'prompt.options' => 'nullable|array|max:10', 'prompt.options.*' => 'required|array:id,text', 'prompt.options.*.id' => 'required|string|max:60', 'prompt.options.*.text' => 'required|string|max:1000',
            'prompt.items' => 'nullable|array|max:10', 'prompt.items.*' => 'required|array:id,text', 'prompt.items.*.id' => 'required|string|max:60', 'prompt.items.*.text' => 'required|string|max:1000',
            'answer_spec' => 'required|array:optionIds,value,text,pairs', 'answer_spec.optionIds' => 'nullable|array|max:10', 'answer_spec.optionIds.*' => 'string|max:60', 'answer_spec.value' => 'nullable|boolean', 'answer_spec.text' => 'nullable|string|max:500', 'answer_spec.pairs' => 'nullable|array|max:10', 'answer_spec.pairs.*' => 'required|array:itemId,optionId', 'answer_spec.pairs.*.itemId' => 'required|string|max:60', 'answer_spec.pairs.*.optionId' => 'required|string|max:60',
            'subject_id' => $create ? 'required|integer|exists:subjects,id' : 'sometimes|integer|exists:subjects,id',
            'explanation' => 'nullable|string|max:4000', 'difficulty' => 'required|integer|min:1|max:5', 'expected_time_ms' => 'nullable|integer|min:100|max:3600000', 'concept_key' => 'nullable|string|max:160',
            'skills' => 'required|array|min:1|max:20', 'skills.*' => 'required|array:skill_version_id,weight_bp', 'skills.*.skill_version_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/|distinct', 'skills.*.weight_bp' => 'required|integer|min:1|max:10000'];
        if ($create) {
            $rules += ['kind' => 'required|in:multiple_choice,true_false,fill_in_blank,sequencing,matching,classification', 'scope' => 'required|in:global,private,school'];
        }

        return $r->validate($rules);
    }

    public function list(Request $r): JsonResponse
    {
        return response()->json($this->questions->list($this->actor($r)));
    }

    public function versionIndex(Request $r): JsonResponse
    {
        $filters = $r->validate([
            'grade_id' => 'nullable|integer|exists:grades,id',
            'subject_id' => 'nullable|integer|exists:subjects,id',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        return response()->json($this->questions->versionIndex($this->actor($r), $filters));
    }

    public function create(Request $r): JsonResponse
    {
        $actor = $this->actor($r);

        return response()->json($this->questions->create($actor, $this->data($r, true)), 201);
    }

    public function revise(Request $r): JsonResponse
    {
        $actor = $this->actor($r);

        return response()->json(['id' => $this->questions->revise($actor, $r->route('question'), $this->data($r, false))], 201);
    }

    public function publish(Request $r): JsonResponse
    {
        $this->questions->publish($this->actor($r), $r->route('question'), $r->route('questionVersion'));

        return response()->json(['message' => 'نسخه سوال منتشر شد.']);
    }

    public function versions(Request $r): JsonResponse
    {
        return response()->json($this->questions->versions($this->actor($r), $r->route('question')));
    }

    public function version(Request $r): JsonResponse
    {
        return response()->json($this->questions->version($this->actor($r), $r->route('question'), $r->route('questionVersion')));
    }

    public function deleteDraft(Request $r): JsonResponse
    {
        $this->questions->deleteDraft(IdentityContext::from($r), $r->route('question'), $r->route('questionVersion'));

        return response()->json(['message' => 'پیش‌نویس حذف شد.']);
    }
}
