<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiKeyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        // Si no hay API_KEY en .env, el middleware queda DESACTIVADO (pasa todo)
        $expected = env('API_KEY');
        if (!$expected) {
            return $next($request);
        }

        $got = $request->header('X-Api-Key');
        if (!$got || !hash_equals($expected, $got)) {
            return response()->json(['ok'=>false,'error'=>'unauthorized'], 401);
        }

        return $next($request);
    }
}
