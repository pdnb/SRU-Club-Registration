<?php

namespace App\Http\Controllers;

use App\Services\Presence\PresenceTracker;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

class PresenceHeartbeatController extends Controller
{
    public function __invoke(Request $request, PresenceTracker $presence): Response
    {
        $sessionKey = 'presence-heartbeat:'.($request->session()->getId() ?: $request->ip());

        if (RateLimiter::tooManyAttempts($sessionKey, 6)) {
            return response()->noContent(429);
        }

        RateLimiter::hit($sessionKey, 10);

        $validated = $request->validate([
            'club_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $clubId = isset($validated['club_id']) ? (int) $validated['club_id'] : null;

        $presence->heartbeat($clubId);

        return response()->noContent();
    }
}
