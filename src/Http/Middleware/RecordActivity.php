<?php

declare(strict_types=1);

namespace Rehla\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Rehla\Services\ProgressTracker;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias: rehla.activity. Add it to your web (and/or api) middleware group
 * and every authenticated request refreshes the user's last-visit time,
 * throttled by rehla.activity.throttle_seconds.
 */
final class RecordActivity
{
    public function __construct(
        private readonly ProgressTracker $tracker,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! (bool) config('rehla.activity.enabled', true)) {
            return $response;
        }

        $user = $request->user();

        if ($user instanceof Model) {
            $throttle = (int) config('rehla.activity.throttle_seconds', 300);
            try {
                $this->tracker->touch($user, $throttle);
            } catch (QueryException $e) {
                // Tracking must never break the host app's request (for
                // example before the Rehla tables exist). Log and carry on.
                report($e);
            }
        }

        return $response;
    }
}
