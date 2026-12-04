<?php

declare(strict_types=1);

namespace Stepwise\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * The panel stays closed until the app names a Gate ability in
 * stepwise.panel.gate and defines it. No ability, no panel.
 */
final class AuthorizePanel
{
    public function handle(Request $request, Closure $next): Response
    {
        $ability = config('stepwise.panel.gate');

        if (! is_string($ability) || $ability === '' || Gate::denies($ability)) {
            abort(403);
        }

        return $next($request);
    }
}
