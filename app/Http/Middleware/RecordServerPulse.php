<?php

namespace App\Http\Middleware;

use App\Services\ServerUptime;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordServerPulse
{
    public function __construct(public ServerUptime $uptime) {}

    /**
     * Runs before any exam check, so a recovery is noticed before anyone is judged for being silent.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->uptime->beat();

        return $next($request);
    }
}
