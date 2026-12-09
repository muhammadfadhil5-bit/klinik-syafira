<?php

namespace App\Http\Middleware;

use App\Services\Bpjs\JknAntreanService;
use App\Services\Bpjs\JknToken;
use Closure;
use Illuminate\Http\Request;

class JknAuth
{
    public function handle(Request $request, Closure $next)
    {
        $error = JknToken::verify((string) $request->header('x-token'), (string) $request->header('x-username'));
        if ($error !== null) {
            return response()->json(JknAntreanService::fail($error));
        }
        return $next($request);
    }
}
