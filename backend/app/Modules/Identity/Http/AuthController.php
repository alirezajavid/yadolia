<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Application\IdentityService;
use App\Shared\Auth\IdentityContext;
use App\Shared\Auth\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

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
        $data = $request->validate(['username' => ['required', 'string', 'max:80'], 'password' => ['required', 'string', 'max:128'], 'choose_school' => ['sometimes', 'boolean'], 'school_id' => $this->role($request) === Role::Manager ? ['nullable', 'string', 'max:80'] : ['nullable', 'string', 'regex:/^[1-9][0-9]{0,18}$/']]);

        return $this->start($request, $this->identity->passwordSession($this->role($request), $data['username'], $data['password'], $data['school_id'] ?? null, $this->role($request) === Role::Manager && ($data['choose_school'] ?? false)));
    }

    public function managerSchools(Request $request): JsonResponse
    {
        $context = IdentityContext::from($request);
        $context->allow(Role::Manager);

        return response()->json($this->identity->managerSchools($context->userId)->get());
    }

    public function selectSchool(Request $request): JsonResponse
    {
        $context = IdentityContext::from($request);
        $context->allow(Role::Manager);
        abort_unless($context->schoolId === null, 409, 'برای انتخاب مدرسه دیگر دوباره وارد شوید.');
        $data = $request->validate(['school_id' => ['required', 'string', 'regex:/^[1-9][0-9]{0,18}$/']]);
        $session = $request->session()->get('identity');
        $session['school_id'] = $data['school_id'];
        unset($session['school_selection_pending']);
        abort_unless($this->identity->resolve($session), 403, 'به این مدرسه دسترسی ندارید.');

        return $this->start($request, $session);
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
            'name' => DB::table('users')->where('id', $context->userId)->value('name'),
            'username' => DB::table('users')->where('id', $context->userId)->value('username'),
            'must_change_password' => (bool) DB::table('users')->where('id', $context->userId)->value('must_change_password')]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $context = IdentityContext::from($request);
        $context->allow(Role::Admin, Role::Manager);
        $data = $request->validate(['current_password' => 'required|string|max:72', 'password' => 'required|string|min:12|max:72|confirmed|different:current_password']);
        abort_if(strlen($data['password']) > 72 || strlen($data['current_password']) > 72, 422, 'رمز عبور بیش از حد طولانی است.');
        abort_if(str_contains($data['password'], "\0") || str_contains($data['current_password'], "\0"), 422, 'رمز عبور معتبر نیست.');
        $credential = $request->session()->get('identity.credential');
        DB::transaction(function () use ($context, $data, $credential): void {
            $user = DB::table('users')->where('id', $context->userId)->where('active', true)->lockForUpdate()->first();
            abort_unless($user && is_string($credential) && hash_equals(hash('sha256', (string) $user->password), $credential), 401);
            abort_unless($user->password && Hash::check($data['current_password'], $user->password), 422, 'رمز فعلی معتبر نیست.');
            DB::table('users')->where('id', $context->userId)->update(['password' => Hash::make($data['password']), 'must_change_password' => false, 'updated_at' => now()]);
            DB::table('audit_logs')->insert(['actor_id' => $context->userId, 'entity_id' => $context->userId, 'action' => $context->role->value.'.password.changed', 'created_at' => now()]);
        });

        return $this->logout($request);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'خارج شدید.', 'csrf_token' => $request->session()->token()]);
    }
}
