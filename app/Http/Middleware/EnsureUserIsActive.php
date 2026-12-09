<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user('api')?->is_active === false, 401, 'Unauthenticated.');

        return $next($request);
    }
}
