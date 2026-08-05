<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    public function test_forwarded_headers_reveal_client_ip_and_https(): void
    {
        Route::get('/__trusted-proxy-probe', function (Request $request) {
            return response()->json([
                'ip' => $request->ip(),
                'secure' => $request->secure(),
            ]);
        });

        $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.1',
        ])->get('/__trusted-proxy-probe', [
            'X-Forwarded-For' => '203.0.113.50',
            'X-Forwarded-Proto' => 'https',
        ])
            ->assertOk()
            ->assertJson([
                'ip' => '203.0.113.50',
                'secure' => true,
            ]);
    }
}
