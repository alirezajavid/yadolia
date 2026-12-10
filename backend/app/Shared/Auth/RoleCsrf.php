<?php

declare(strict_types=1);

namespace App\Shared\Auth;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RoleCsrf
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe()) {
            $token = $request->header('X-CSRF-TOKEN');
            abort_unless(is_string($token) && hash_equals($request->session()->token(), $token), 419);
        }

        return $next($request);
    }
}
