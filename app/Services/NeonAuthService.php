<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class NeonAuthService
{
    protected ?string $baseUrl;

    protected ?string $jwksUrl;

    public function __construct()
    {
        $this->baseUrl = config('services.neon_auth.base_url');
        $this->jwksUrl = config('services.neon_auth.jwks_url');
    }

    public function isConfigured(): bool
    {
        return ! empty($this->baseUrl) && ! empty($this->jwksUrl);
    }

    /**
     * Fetch the branch's JWKS from NEON_AUTH_JWKS_URL.
     *
     * @return array<string, mixed>
     */
    public function getJwks(): array
    {
        if (empty($this->jwksUrl)) {
            throw new \RuntimeException('NEON_AUTH_JWKS_URL is not configured.');
        }

        $response = Http::timeout(10)->get($this->jwksUrl);
        if (! $response->successful()) {
            throw new \RuntimeException("Failed to fetch Neon Auth JWKS (HTTP {$response->status()}).");
        }

        return $response->json() ?? [];
    }

    /**
     * Verify a Neon Auth JWT (EdDSA / Ed25519) against NEON_AUTH_JWKS_URL.
     *
     * @return array<string, mixed>
     */
    public function verifyJwt(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new \InvalidArgumentException('Malformed JWT.');
        }

        [$headerB64, $payloadB64, $sigB64] = $parts;
        $header = json_decode($this->base64UrlDecode($headerB64), true);
        $payload = json_decode($this->base64UrlDecode($payloadB64), true);

        if (! is_array($header) || ! is_array($payload)) {
            throw new \InvalidArgumentException('Invalid JWT JSON.');
        }

        if (isset($payload['exp']) && time() >= (int) $payload['exp']) {
            throw new \RuntimeException('JWT has expired.');
        }

        $jwks = $this->getJwks();
        $keys = $jwks['keys'] ?? [];
        $kid = $header['kid'] ?? null;

        $matchedKey = null;
        foreach ($keys as $key) {
            if ($kid === null || ($key['kid'] ?? null) === $kid) {
                $matchedKey = $key;
                break;
            }
        }

        if (! $matchedKey) {
            throw new \RuntimeException('Matching JWK not found.');
        }

        $signingInput = "{$headerB64}.{$payloadB64}";
        $signature = $this->base64UrlDecode($sigB64);

        if (($matchedKey['kty'] ?? '') === 'OKP' && ($matchedKey['crv'] ?? '') === 'Ed25519') {
            $publicKey = $this->base64UrlDecode((string) ($matchedKey['x'] ?? ''));
            if (! sodium_crypto_sign_verify_detached($signature, $signingInput, $publicKey)) {
                throw new \RuntimeException('Invalid Ed25519 JWT signature.');
            }
        } else {
            throw new \RuntimeException('Unsupported JWK key type: '.($matchedKey['kty'] ?? 'unknown'));
        }

        return $payload;
    }

    /**
     * Forward an auth request (e.g. get-session, sign-up/email, sign-in/email) to NEON_AUTH_BASE_URL.
     *
     * @param  array<string, mixed>  $body
     * @return array{status: int, data: mixed}
     */
    public function request(string $method, string $path, array $body = [], ?string $bearerToken = null): array
    {
        if (empty($this->baseUrl)) {
            throw new \RuntimeException('NEON_AUTH_BASE_URL is not configured.');
        }

        $url = rtrim($this->baseUrl, '/').'/'.ltrim($path, '/');
        $client = Http::timeout(10)->acceptJson();

        if ($bearerToken) {
            $client = $client->withToken($bearerToken);
        }

        $response = match (strtoupper($method)) {
            'GET' => $client->get($url, $body),
            'POST' => $client->post($url, $body),
            default => throw new \InvalidArgumentException("Unsupported method {$method}"),
        };

        return [
            'status' => $response->status(),
            'data' => $response->json() ?? $response->body(),
        ];
    }

    protected function base64UrlDecode(string $input): string
    {
        $remainder = strlen($input) % 4;
        if ($remainder) {
            $input .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($input, '-_', '+/')) ?: '';
    }
}
