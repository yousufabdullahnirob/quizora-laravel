<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Sends signed-in users who wander into another role's area back to their own dashboard.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        if ($request->user()->role !== $role) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Forbidden'], 403)
                : redirect($request->user()->homeUrl());
        }

        return $next($request);
    }
}
