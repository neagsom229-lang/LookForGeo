<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Auth\SupabaseAuthVerifier;
use App\Services\Auth\SupabaseIdentityMapper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SupabaseAuthController extends Controller
{
    public function redirectToGoogle(Request $request)
    {
        $supabaseUrl = rtrim((string) config('services.supabase.url', ''), '/');
        $publishableKey = (string) config('services.supabase.publishable_key', '');
        if ($supabaseUrl === '' || $publishableKey === '') {
            return redirect('/login')->withErrors(['email' => 'Google sign-in is not configured.']);
        }

        $state = Str::random(64);
        $verifier = rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $request->session()->put('supabase_oauth', [
            'state' => $state,
            'verifier' => $verifier,
            'intent' => 'login',
            'user_id' => null,
            'started_at' => now()->timestamp,
            'return_to' => '/',
        ]);

        $callback = rtrim($request->getSchemeAndHttpHost(), '/').'/auth/callback';
        $query = http_build_query([
            'provider' => 'google',
            'redirect_to' => $callback,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => $state,
        ]);

        return redirect()->away($supabaseUrl.'/auth/v1/authorize?'.$query);
    }

    public function callback(Request $request, SupabaseAuthVerifier $verifier, SupabaseIdentityMapper $mapper)
    {
        $oauth = $request->session()->pull('supabase_oauth');
        if (! is_array($oauth)) {
            return redirect('/login')->withErrors(['email' => 'Google sign-in session expired. Please try again.']);
        }

        $error = $request->query('error_description') ?: $request->query('error');
        if (is_string($error) && $error !== '') {
            Log::warning('supabase_oauth_callback_error', ['error' => Str::limit($error, 120)]);

            return redirect('/login')->withErrors(['email' => 'Google sign-in was cancelled or failed.']);
        }

        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');
        $expectedState = (string) ($oauth['state'] ?? '');
        $codeVerifier = (string) ($oauth['verifier'] ?? '');
        $intent = (string) ($oauth['intent'] ?? 'login');
        $startedAt = (int) ($oauth['started_at'] ?? 0);

        // Supabase PKCE callback returns code (and may not echo our custom state).
        // We rely on one-time session-stored verifier + PKCE + 10-minute expiry.
        if ($expectedState === '' || $codeVerifier === '') {
            Log::warning('supabase_oauth_state_missing_session', [
                'has_expected_state' => $expectedState !== '',
                'has_verifier' => $codeVerifier !== '',
                'host' => $request->getHost(),
            ]);

            return redirect('/login')->withErrors(['email' => 'Invalid Google sign-in state. Please try again.']);
        }
        if ($state !== '' && ! hash_equals($expectedState, $state)) {
            Log::warning('supabase_oauth_state_mismatch', [
                'has_expected_state' => true,
                'has_query_state' => true,
                'state_length_match' => strlen($expectedState) === strlen($state),
                'started_at_present' => $startedAt > 0,
                'host' => $request->getHost(),
                'scheme' => $request->getScheme(),
            ]);

            return redirect('/login')->withErrors(['email' => 'Invalid Google sign-in state. Please try again.']);
        }
        if ($code === '') {
            return redirect('/login')->withErrors(['email' => 'Missing Google sign-in code. Please try again.']);
        }
        if ($startedAt > 0 && (now()->timestamp - $startedAt) > 600) {
            return redirect('/login')->withErrors(['email' => 'Google sign-in expired. Please try again.']);
        }
        if ($intent !== 'login') {
            return redirect('/login')->withErrors(['email' => 'Unsupported Google sign-in flow.']);
        }

        $supabaseUrl = rtrim((string) config('services.supabase.url', ''), '/');
        $publishableKey = (string) config('services.supabase.publishable_key', '');
        if ($supabaseUrl === '' || $publishableKey === '') {
            return redirect('/login')->withErrors(['email' => 'Google sign-in is not configured.']);
        }

        try {
            $tokenResponse = Http::timeout(10)
                ->asJson()
                ->acceptJson()
                ->withHeaders(['apikey' => $publishableKey])
                ->post($supabaseUrl.'/auth/v1/token?grant_type=pkce', [
                    'auth_code' => $code,
                    'code_verifier' => $codeVerifier,
                ]);
        } catch (\Throwable $e) {
            Log::warning('supabase_oauth_code_exchange_failed', ['reason' => 'http_exception']);

            return redirect('/login')->withErrors(['email' => 'Unable to complete Google sign-in right now.']);
        }

        if (! $tokenResponse->ok()) {
            return redirect('/login')->withErrors(['email' => 'Google sign-in could not be completed.']);
        }

        $accessToken = $tokenResponse->json('access_token');
        if (! is_string($accessToken) || $accessToken === '') {
            return redirect('/login')->withErrors(['email' => 'Google sign-in token was missing.']);
        }

        $verified = $verifier->verifyAccessToken($accessToken);
        unset($accessToken);
        $identity = $verified['user'] ?? null;
        if (! $verified['ok'] || ! is_array($identity)) {
            return redirect('/login')->withErrors(['email' => $verified['error'] ?? 'Google sign-in could not be verified.']);
        }

        $result = $mapper->resolveForLogin($identity);
        $user = $result['user'] ?? null;
        if (! $result['ok'] || ! $user instanceof User) {
            return redirect('/login')->withErrors(['email' => $result['error'] ?? 'Unable to sign in with Google.']);
        }

        Auth::login($user, false);
        $request->session()->regenerate();

        return redirect('/')->with('success', 'Welcome, '.$user->name.'!');
    }
}
