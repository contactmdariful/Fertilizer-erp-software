<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Disabled accounts stop working at once; a temporary password only allows changing it. */
class ActiveUser
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user && $user->active, 401, 'অ্যাকাউন্টটি বন্ধ');
        if ($user->must_change_password && ! $request->is('api/me', 'api/logout', 'api/profile/password')) {
            return response()->json(['message' => 'আগে নতুন পাসওয়ার্ড দিন', 'code' => 'change_password'], 403);
        }

        return $next($request);
    }
}
