<?php

declare(strict_types=1);

namespace App\Shared\Auth;

use App\Modules\Identity\Application\IdentityService;
use Closure;
use Illuminate\Http\Request;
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
        $request->attributes->set(IdentityContext::class, $context);

        return $next($request);
    }
}
