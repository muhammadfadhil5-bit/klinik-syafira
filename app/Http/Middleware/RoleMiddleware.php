<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();
        abort_unless($user && $user->hasRole(...$roles), 403, 'Anda tidak memiliki akses ke halaman ini.');
        return $next($request);
    }
}
