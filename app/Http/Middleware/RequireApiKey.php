<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $provided = $request->header('X-Api-Key');
        $expected = config('services.taxixi.api_key');

        if (!$expected || !hash_equals((string)$expected, (string)$provided)) {
            return response()->json(['ok'=>false,'error'=>'unauthorized'], 401);
        }

        return $next($request);
    }
}