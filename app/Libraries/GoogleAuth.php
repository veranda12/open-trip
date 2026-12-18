<?php

namespace App\Libraries;

use Throwable;

/**
 * Sign in with Google, authorization code flow on the server. .env: GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET.
 * The redirect URI is built from the host of the request (see Config\App::$tunnelHosts), so every address the site is
 * opened on (localhost, ngrok, the real domain) must be listed under "Authorized redirect URIs" in Google Cloud Console.
 * The id_token comes straight from Google's token endpoint over TLS, so its signature is not checked again (as Google
 * documents); issuer, audience, expiry, nonce and email_verified are.
 */
class GoogleAuth
{
    private const AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public static function enabled(): bool
    {
        return trim((string) env('GOOGLE_CLIENT_ID', '')) !== '' && trim((string) env('GOOGLE_CLIENT_SECRET', '')) !== '';
    }

    public static function redirectUri(): string
    {
        return base_url('auth/google/callback');
    }

    public static function authUrl(string $state, string $nonce): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => env('GOOGLE_CLIENT_ID'), 'redirect_uri' => self::redirectUri(), 'response_type' => 'code',
            'scope' => 'openid email profile', 'state' => $state, 'nonce' => $nonce, 'prompt' => 'select_account',
        ]);
    }

    /** Claims {sub, email, name} of the signed-in Google user; throws TripException when anything does not check out. */
    public function claims(string $code, string $nonce): array
    {
        try {
            $res = \Config\Services::curlrequest([], null, null, false)->request('POST', self::TOKEN_URL, [
                'form_params' => ['code' => $code, 'client_id' => env('GOOGLE_CLIENT_ID'), 'client_secret' => env('GOOGLE_CLIENT_SECRET'),
                    'redirect_uri' => self::redirectUri(), 'grant_type' => 'authorization_code'],
                'timeout' => 15, 'http_errors' => false,
            ]);
            $data = json_decode((string) $res->getBody(), true);
        } catch (Throwable $e) {
            log_message('error', '[google] token request failed: {m}', ['m' => $e->getMessage()]);
            throw new TripException(lang('Site.authGoogleFail'), 502);
        }
        $parts = explode('.', (string) ($data['id_token'] ?? ''));
        $c     = count($parts) === 3 ? json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true) : null;
        if (! is_array($c)) {
            log_message('warning', '[google] token endpoint answered {s}: {e}', ['s' => $res->getStatusCode(), 'e' => (string) ($data['error'] ?? '?')]);
            throw new TripException(lang('Site.authGoogleFail'), 502);
        }
        $ok = in_array($c['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true)
            && ($c['aud'] ?? '') === env('GOOGLE_CLIENT_ID') && (int) ($c['exp'] ?? 0) > time()
            && hash_equals($nonce, (string) ($c['nonce'] ?? '')) && ($c['sub'] ?? '') !== '' && strlen((string) $c['sub']) <= 40;
        if (! $ok) {
            throw new TripException(lang('Site.authGoogleFail'), 502);
        }
        // an unverified Google email must not be trusted to identify the owner of the address
        if (($c['email_verified'] ?? false) !== true || ! filter_var($c['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            throw new TripException(lang('Site.authGoogleEmail'), 403);
        }

        return ['sub' => (string) $c['sub'], 'email' => strtolower((string) $c['email']), 'name' => trim((string) ($c['name'] ?? ''))];
    }
}
