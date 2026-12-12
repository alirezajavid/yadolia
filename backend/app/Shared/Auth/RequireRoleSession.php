<?php

declare(strict_types=1);

namespace App\Shared\Auth;

use App\Modules\Identity\Application\IdentityService;
use App\Modules\Identity\Http\AuthController;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class RequireRoleSession
{
    public function __construct(private IdentityService $identity) {}

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session()->get('identity');
        abort_unless(is_array($session) && ($session['role'] ?? null) === $request->route('role'), 401);
        $context = $this->identity->resolve($session);
        if ($context === null) {
            $request->session()->invalidate();
            abort(401);
        }
        if (DB::table('users')->where('id', $context->userId)->value('must_change_password')) {
            abort_unless(in_array($request->route()->getActionMethod(), ['me', 'logout', 'changePassword'], true)
                && $request->route()->getControllerClass() === AuthController::class, 403, 'ابتدا رمز عبور خود را تغییر دهید.');
        }
        if ($context->role === Role::Manager && $context->schoolId === null) {
            abort_unless($request->route()->getControllerClass() === AuthController::class
                && in_array($request->route()->getActionMethod(), ['me', 'logout', 'changePassword', 'managerSchools', 'selectSchool'], true), 403, 'ابتدا مدرسه خود را انتخاب کنید.');
        }
        $request->attributes->set(IdentityContext::class, $context);

        return $next($request);
    }
}
