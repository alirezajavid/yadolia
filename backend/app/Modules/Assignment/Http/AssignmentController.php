<?php

declare(strict_types=1);

namespace App\Modules\Assignment\Http;

use App\Modules\Assignment\Application\AssignmentService;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AssignmentController
{
    public function __construct(private AssignmentService $assignments) {}

    public function index(Request $r): JsonResponse
    {
        $actor = IdentityContext::from($r);

        return response()->json($actor->role === Role::Student ? $this->assignments->studentList($actor) : $this->assignments->staffList($actor));
    }

    public function create(Request $r): JsonResponse
    {
        $actor = IdentityContext::from($r);
        $actor->allow(Role::Teacher, Role::Manager);
        $data = $r->validate(['game_version_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/', 'classroom_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/', 'student_ids' => 'nullable|array|min:1|max:500', 'student_ids.*' => 'required|string|regex:/^[1-9][0-9]{0,18}$/|distinct', 'starts_at' => 'nullable|date', 'due_at' => 'nullable|date', 'attempt_limit' => 'nullable|integer|min:1|max:100', 'mandatory' => 'nullable|boolean']);

        return response()->json(['id' => $this->assignments->create($actor, $data)], 201);
    }

    public function stages(Request $r): JsonResponse
    {
        return response()->json($this->assignments->stages(IdentityContext::from($r), $r->route('assignment')));
    }

    public function overrideStage(Request $r): JsonResponse
    {
        $actor = IdentityContext::from($r);
        $actor->allow(Role::Teacher, Role::Manager);
        $data = $r->validate(['student_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/', 'stage_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/', 'action' => 'required|in:unlock,approve', 'reason' => 'required|string|min:3|max:1000']);
        $this->assignments->overrideStage($actor, $r->route('assignment'), $data);

        return response()->json(['message' => 'تصمیم معلم ثبت شد.']);
    }

    public function recommendations(Request $r): JsonResponse
    {
        return response()->json($this->assignments->studentRecommendations(IdentityContext::from($r)));
    }
}
