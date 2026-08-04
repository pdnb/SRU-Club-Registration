<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffConsoleAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if ($user->canAccessStaffConsole()) {
            return $next($request);
        }

        $user->loadMissing('roles');

        if ($user->roles->isEmpty()) {
            return redirect()->route('auth.pending');
        }

        abort(403);
    }
}
