<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle($request, Closure $next, ...$roles)
{
    $user = Auth::user();

    // 1. AUTH CHECK FIRST (WAJIB)
    if (!$user) {
        return response()->json([
            'message' => 'Unauthenticated'
        ], 401);
    }

    // 2. ROLE CHECK AFTER AUTH
    if (!in_array($user->role, $roles)) {
        return response()->json([
            'message' => 'Forbidden'
        ], 403);
    }

    return $next($request);
}


}
