<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SupabaseAuthVerifier
{
    /**
     * @return array{ok:bool,user?:array,error?:string}
     */
    public function verifyAccessToken(string $accessToken): array
    {
        $baseUrl = rtrim((string) config('services.supabase.url', ''), '/');
        $publishableKey = (string) config('services.supabase.publishable_key', '');

        if ($baseUrl === '' || $publishableKey === '' || $accessToken === '') {
            return ['ok' => false, 'error' => 'Supabase auth is not configured.'];
        }

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->withHeaders([
                    'apikey' => $publishableKey,
                    'Authorization' => 'Bearer '.$accessToken,
                ])
                ->get($baseUrl.'/auth/v1/user');
        } catch (\Throwable $e) {
            Log::warning('supabase_auth_verify_failed', ['reason' => 'http_exception']);

            return ['ok' => false, 'error' => 'Unable to verify Google sign-in right now.'];
        }

        if (! $response->ok()) {
            return ['ok' => false, 'error' => 'Google sign-in could not be verified.'];
        }

        $user = $response->json();
        if (! is_array($user)) {
            return ['ok' => false, 'error' => 'Invalid authentication response.'];
        }

        $id = $user['id'] ?? null;
        $email = $user['email'] ?? null;
        $emailConfirmedAt = $user['email_confirmed_at'] ?? null;
        $identities = $user['identities'] ?? null;

        if (! is_string($id) || $id === '' || ! is_string($email) || $email === '') {
            return ['ok' => false, 'error' => 'Invalid authentication identity.'];
        }
        if (! is_string($emailConfirmedAt) || trim($emailConfirmedAt) === '') {
            return ['ok' => false, 'error' => 'Google email is not verified.'];
        }
        if (! is_array($identities)) {
            return ['ok' => false, 'error' => 'Missing identity provider information.'];
        }

        $googleIdentity = null;
        foreach ($identities as $identity) {
            if (is_array($identity) && ($identity['provider'] ?? null) === 'google') {
                $googleIdentity = $identity;
                break;
            }
        }
        if ($googleIdentity === null) {
            return ['ok' => false, 'error' => 'Google identity was not found.'];
        }

        $identityData = $googleIdentity['identity_data'] ?? null;
        $emailVerified = is_array($identityData) ? ($identityData['email_verified'] ?? null) : null;
        $isVerified = $emailVerified === true || $emailVerified === 'true' || $emailVerified === 1;
        if (! $isVerified) {
            return ['ok' => false, 'error' => 'Google email is not verified.'];
        }

        $identityEmail = is_array($identityData) ? ($identityData['email'] ?? null) : null;
        if (is_string($identityEmail) && $identityEmail !== '' && strcasecmp($identityEmail, $email) !== 0) {
            return ['ok' => false, 'error' => 'Google email does not match the verified account email.'];
        }

        return [
            'ok' => true,
            'user' => [
                'id' => $id,
                'email' => $email,
                'email_confirmed_at' => $emailConfirmedAt,
                'provider' => 'google',
            ],
        ];
    }
}
