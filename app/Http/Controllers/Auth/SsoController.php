<?php

namespace App\Http\Controllers\Auth;

use App\Services\Auth\SsoUserProvisioner;
use App\Support\StaffPostLoginRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SsoController
{
    public function redirect(): Response
    {
        return Socialite::driver('oidc')->redirect();
    }

    public function callback(SsoUserProvisioner $provisioner): RedirectResponse
    {
        try {
            $oidcUser = Socialite::driver('oidc')->user();
        } catch (Throwable $e) {
            Log::warning('OIDC callback failed', ['message' => $e->getMessage()]);

            return redirect()
                ->route('login')
                ->withErrors(['sso' => 'เข้าสู่ระบบด้วย SSO ไม่สำเร็จ กรุณาลองอีกครั้ง']);
        }

        $user = $provisioner->findOrCreateFromOidc(
            subject: $oidcUser->getId(),
            email: $oidcUser->getEmail(),
            name: $oidcUser->getName(),
        );

        if (! $user->is_active) {
            return redirect()
                ->route('login')
                ->withErrors(['sso' => 'บัญชีนี้ถูกปิดการใช้งาน']);
        }

        Auth::login($user, remember: true);
        request()->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(StaffPostLoginRedirect::destination($user));
    }
}
