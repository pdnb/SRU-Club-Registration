<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SsoUserProvisioner
{
    public function findOrCreateFromOidc(?string $subject, ?string $email, ?string $name): User
    {
        $subject = is_string($subject) ? trim($subject) : '';

        if ($subject === '') {
            throw ValidationException::withMessages([
                'sso' => 'ไม่สามารถยืนยันตัวตนจากมหาวิทยาลัยได้ (missing sub)',
            ]);
        }

        $email = is_string($email) ? trim($email) : null;
        $email = $email !== '' ? $email : null;
        $displayName = is_string($name) ? trim($name) : '';
        if ($displayName === '') {
            $displayName = $email ?? 'SSO User';
        }

        return DB::transaction(function () use ($subject, $email, $displayName) {
            $user = User::query()->where('external_subject', $subject)->first();

            if ($user === null && $email !== null) {
                $user = User::query()
                    ->where('email', $email)
                    ->whereNull('external_subject')
                    ->first();
            }

            if ($user === null) {
                $user = new User;
                $user->auth_provider = 'sso';
                $user->is_active = true;
            }

            $user->external_subject = $subject;
            $user->auth_provider = 'sso';
            $user->name = $displayName;

            if ($email !== null) {
                $user->email = $email;
            } elseif ($user->email === null) {
                $domain = (string) config('services.oidc.allowed_domain', 'sru.ac.th');
                $user->email = $domain !== ''
                    ? $subject.'@'.$domain
                    : $subject.'@sso.local';
            }

            $user->save();

            return $user->fresh(['roles.permissions']);
        });
    }
}
