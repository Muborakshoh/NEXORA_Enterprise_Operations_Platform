<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * module:crm requires crm.view for reading and crm.manage for everything else.
 */
class AuthorizeModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        Gate::authorize($module.($request->isMethodSafe() ? '.view' : '.manage'));

        return $next($request);
    }
}
