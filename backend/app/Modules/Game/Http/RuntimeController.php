<?php

declare(strict_types=1);

namespace App\Modules\Game\Http;

use App\Modules\Game\Application\GameRuntime;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RuntimeController
{
    public function __construct(private GameRuntime $runtime) {}

    private function student(Request $r): IdentityContext
    {
        $actor = IdentityContext::from($r);
        $actor->allow(Role::Student);

        return $actor;
    }

    public function start(Request $r): JsonResponse
    {
        $actor = $this->student($r);
        $d = $r->validate(['stage_id' => 'required|string|regex:/^[1-9][0-9]{0,18}$/', 'request_id' => 'required|ulid']);

        return response()->json($this->runtime->start($actor, $r->route('assignment'), $d['stage_id'], $d['request_id']), 201);
    }

    public function next(Request $r): JsonResponse
    {
        return response()->json($this->runtime->next($this->student($r), $r->route('session')));
    }

    public function event(Request $r): JsonResponse
    {
        $actor = $this->student($r);
        $d = $r->validate(['schemaVersion' => 'required|integer|in:1', 'eventId' => 'required|ulid', 'sessionId' => 'required|string|regex:/^[1-9][0-9]{0,18}$/', 'itemId' => 'nullable|string|regex:/^[1-9][0-9]{0,18}$/', 'type' => 'required|in:answer.submitted,item.presented,activity.paused,activity.resumed,session.complete_requested', 'clientSequence' => 'nullable|integer|min:0|max:2147483647', 'clientOccurredAt' => 'nullable|date', 'payload' => 'present|array']);
        abort_unless($d['sessionId'] === $r->route('session'), 422);
        abort_unless(count(array_diff(array_keys($r->all()), array_keys($d))) === 0, 422);
        if ($d['type'] === 'answer.submitted') {
            abort_unless(array_keys($d['payload']) === ['answer'] && is_array($d['payload']['answer']) && isset($d['itemId']), 422);
        } elseif ($d['type'] === 'session.complete_requested') {
            abort_unless($d['payload'] === [] && ! isset($d['itemId']), 422);
        } else {
            abort_unless($d['payload'] === [] && isset($d['itemId']), 422);
        }

        return response()->json($this->runtime->event($actor, $r->route('session'), $d));
    }
}
