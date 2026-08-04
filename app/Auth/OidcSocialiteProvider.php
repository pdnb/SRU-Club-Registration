<?php

namespace App\Auth;

use Illuminate\Support\Arr;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;
use RuntimeException;

class OidcSocialiteProvider extends AbstractProvider implements ProviderInterface
{
    /**
     * SRU uapp OAuth often issues tokens without openid scopes.
     *
     * @var list<string>
     */
    protected $scopes = [];

    protected $scopeSeparator = ' ';

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->authorizeUrl(), $state);
    }

    protected function getTokenUrl(): string
    {
        return $this->requiredConfig('token_url', 'OIDC_TOKEN_URL');
    }

    /**
     * @param  array<string, mixed>  $user
     */
    protected function mapUserToObject(array $user): User
    {
        $payload = $this->normalizeUserPayload($user);

        $username = $this->stringValue($payload, ['preferred_username', 'username', 'user_name', 'login', 'uid']);
        $email = $this->stringValue($payload, ['email', 'mail']);
        $domain = (string) config('services.oidc.allowed_domain', '');

        if ($email === null && $username !== null && $domain !== '') {
            $email = str_contains($username, '@') ? $username : $username.'@'.$domain;
        }

        $id = $this->stringValue($payload, ['sub', 'id', 'user_id', 'uuid'])
            ?? $username
            ?? $email;

        $name = Arr::get($user, 'name');

        if (! $name) {
            $givenName = Arr::get($user, 'first_name_th', '');
            $familyName = Arr::get($user, 'last_name_th', '');
            $name = trim($givenName.' '.$familyName) ?: null;
        }

        return (new User)->setRaw($payload)->map([
            'id' => $id,
            'nickname' => $username ?? $email,
            'name' => $name,
            'email' => $email,
            'avatar' => $this->stringValue($payload, ['picture', 'avatar', 'avatar_url']),
        ]);
    }

    /**
     * @param  string  $token
     * @return array<string, mixed>
     */
    protected function getUserByToken($token): array
    {
        $endpoint = $this->requiredConfig('userinfo_url', 'OIDC_USERINFO_URL');

        $response = $this->getHttpClient()->get($endpoint, [
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.$token,
            ],
        ]);

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $response->getBody(), true) ?: [];

        return $payload;
    }

    protected function authorizeUrl(): string
    {
        return $this->requiredConfig('authorize_url', 'OIDC_AUTHORIZE_URL');
    }

    protected function requiredConfig(string $key, string $envName): string
    {
        $value = (string) config('services.oidc.'.$key, '');

        if ($value === '') {
            throw new RuntimeException($envName.' is not configured.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $user
     * @return array<string, mixed>
     */
    protected function normalizeUserPayload(array $user): array
    {
        foreach (['data', 'user', 'result', 'profile'] as $wrap) {
            if (isset($user[$wrap]) && is_array($user[$wrap])) {
                /** @var array<string, mixed> $nested */
                $nested = $user[$wrap];

                return array_merge($user, $nested);
            }
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    protected function stringValue(array $payload, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $payload[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }

            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }
        }

        return null;
    }
}
