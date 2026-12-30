<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** PostgreSQL stores neither NUL bytes nor invalid UTF-8: a clear answer instead of a database error. */
class RejectUnreadableText
{
    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->all();
        array_walk_recursive($input, function (mixed $value) {
            abort_if(
                is_string($value) && (str_contains($value, "\0") || ! mb_check_encoding($value, 'UTF-8')),
                422,
                'The request contains text that cannot be read.',
            );
        });

        return $next($request);
    }
}
