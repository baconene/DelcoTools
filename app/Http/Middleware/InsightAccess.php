<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the JSON insights sign-in setting (config insights.require_login).
 *
 * Mode "app" guards the insight pages: when sign-in is required, guests are sent to the login page.
 * Mode "login" guards the sign-in pages: they only exist while sign-in is required.
 */
class InsightAccess
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $mode = 'app'): Response
    {
        $requireLogin = (bool) config('insights.require_login');

        if ($mode === 'login' && ! $requireLogin) {
            abort(404);
        }

        if ($mode === 'app' && $requireLogin && ! $request->user()) {
            return redirect()->guest(route('login'));
        }

        return $next($request);
    }
}
