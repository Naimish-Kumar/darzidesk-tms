<?php

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Verifies Google / Apple ID tokens server-side so the API never trusts an
 * email address sent by the client.
 */
class SocialTokenVerifier
{
    /**
     * @return array{email: string, sub: string, name: ?string}|null  Verified identity, or null when invalid.
     */
    public static function verify(string $provider, string $idToken): ?array
    {
        if ($idToken === '') {
            return null;
        }

        try {
            return match (strtolower($provider)) {
                'google' => self::verifyGoogle($idToken),
                'apple' => self::verifyApple($idToken),
                default => null,
            };
        } catch (\Throwable $e) {
            \Log::warning('Social token verification failed: ' . $e->getMessage());
            return null;
        }
    }

    private static function verifyGoogle(string $idToken): ?array
    {
        $response = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $idToken]);
        if (!$response->ok()) {
            return null;
        }
        $claims = $response->json();

        $allowedAudiences = self::allowedAudiences('services.google.client_ids', 'services.google.client_id');
        if (empty($allowedAudiences) || !in_array($claims['aud'] ?? '', $allowedAudiences, true)) {
            return null;
        }
        if (!in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) {
            return null;
        }
        if (($claims['exp'] ?? 0) < time()) {
            return null;
        }
        if (empty($claims['email']) || !filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        return ['email' => strtolower($claims['email']), 'sub' => (string) $claims['sub'], 'name' => $claims['name'] ?? null];
    }

    private static function verifyApple(string $idToken): ?array
    {
        $jwks = Cache::remember('apple_auth_jwks', now()->addHours(12), function () {
            return Http::timeout(10)->get('https://appleid.apple.com/auth/keys')->throw()->json();
        });

        $claims = (array) JWT::decode($idToken, JWK::parseKeySet($jwks, 'RS256'));

        $allowedAudiences = self::allowedAudiences('services.apple.client_ids', null);
        if (empty($allowedAudiences) || !in_array($claims['aud'] ?? '', $allowedAudiences, true)) {
            return null;
        }
        if (($claims['iss'] ?? '') !== 'https://appleid.apple.com') {
            return null;
        }
        if (empty($claims['email'])) {
            return null;
        }

        return ['email' => strtolower($claims['email']), 'sub' => (string) $claims['sub'], 'name' => null];
    }

    private static function allowedAudiences(string $listKey, ?string $singleKey): array
    {
        $ids = array_filter(array_map('trim', explode(',', (string) config($listKey, ''))));
        if ($singleKey && config($singleKey)) {
            $ids[] = config($singleKey);
        }
        return array_values(array_unique($ids));
    }
}
