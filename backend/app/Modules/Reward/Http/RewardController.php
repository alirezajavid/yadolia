<?php

declare(strict_types=1);

namespace App\Modules\Reward\Http;

use App\Modules\Assignment\Application\AssignmentService;
use App\Modules\Reward\Application\Rewards;
use App\Shared\Auth\IdentityContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RewardController
{
    public function __construct(private AssignmentService $assignments, private Rewards $rewards) {}

    public function index(Request $request): JsonResponse
    {
        $actor = IdentityContext::from($request);

        return response()->json($this->rewards->summary($actor->school(), $this->assignments->studentId($actor)));
    }
}
