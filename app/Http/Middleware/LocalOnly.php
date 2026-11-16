<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LocalOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        // While a public tunnel is used for PayMongo webhook testing, the
        // demo admin pages MUST NOT be reachable without real authentication.
        abort_unless(app()->environment('local') && !config('paymongo.test_mode'), 404);
        return $next($request);
    }
}
