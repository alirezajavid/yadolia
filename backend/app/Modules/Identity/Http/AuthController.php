<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Application\IdentityService;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AuthController
{
    public function __construct(private IdentityService $identity) {}

    public function csrf(Request $request): JsonResponse
    {
        return response()->json(['csrf_token' => $request->session()->token()]);
    }

    private function role(Request $request): Role
    {
        return Role::from($request->route('role'));
    }

    private function start(Request $request, array $session): JsonResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('identity', $session);

        return response()->json(['role' => $session['role'], 'school_id' => $session['school_id'], 'csrf_token' => $request->session()->token()]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:80'], 'password' => ['required', 'string', 'max:128'], 'school_id' => ['nullable', 'ulid']]);

        return $this->start($request, $this->identity->passwordSession($this->role($request), $data['username'], $data['password'], $data['school_id'] ?? null));
    }

    public function exchange(Request $request): JsonResponse
    {
        abort_unless($this->role($request) === Role::Student, 404);
        $data = $request->validate(['token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/']]);

        return $this->start($request, $this->identity->linkSession($data['token']));
    }

    public function redeem(Request $request): JsonResponse
    {
        abort_if($this->role($request) === Role::Admin, 404);
        $data = $request->validate(['token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'], 'username' => ['required', 'string', 'regex:/^[A-Za-z0-9_.-]{3,80}$/'], 'password' => ['required', 'string', 'min:10', 'max:72', 'confirmed']]);
        abort_if(strlen($data['password']) > 72, 422, 'رمز عبور بیش از حد طولانی است.');
        $this->identity->redeem($this->role($request), $data['token'], $data['username'], $data['password']);

        return response()->json(['message' => 'حساب فعال شد.']);
    }

    public function me(Request $request): JsonResponse
    {
        $context = IdentityContext::from($request);

        return response()->json(['id' => $context->userId, 'role' => $context->role->value, 'school_id' => $context->schoolId, 'membership_id' => $context->membershipId,
            'name' => DB::table('users')->where('id', $context->userId)->value('name')]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'خارج شدید.', 'csrf_token' => $request->session()->token()]);
    }
}
