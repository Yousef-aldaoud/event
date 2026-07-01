<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckRole
{
    public function handle(Request $request, Closure $next, ...$roles)
    {
        // تأكد إن المستخدم مسجل دخول
        if (!auth()->check()) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        // تأكد إن دور المستخدم مسموح له
        if (!in_array(auth()->user()->role, $roles)) {
            return response()->json(['message' => 'Forbidden - You do not have permission'], 403);
        }

        return $next($request);
    }
}
