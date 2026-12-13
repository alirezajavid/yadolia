<?php

declare(strict_types=1);

namespace App\Shared\Auth;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Symfony\Component\HttpFoundation\Response;

final class RoleOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        $role = Role::tryFrom((string) $request->route('role'));
        abort_unless($role !== null, 404);
        $origin = config('yadolia.origins.'.$role->value);
        $pdfNavigation = $request->isMethod('GET')
            && $request->routeIs('library.read')
            && $request->headers->get('Origin') === null
            && $request->headers->get('Sec-Fetch-Mode') === 'navigate';
        abort_unless(is_string($origin) && $origin !== '' && ($request->headers->get('Origin') === $origin || $pdfNavigation), 403);
        abort_unless(count(array_keys(config('yadolia.origins', []), $origin, true)) === 1, 403);
        config(['session.cookie' => 'yadolia_'.$role->value.'_session', 'session.domain' => null, 'session.path' => '/', 'session.http_only' => true]);
        app(SessionManager::class)->forgetDrivers();
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
