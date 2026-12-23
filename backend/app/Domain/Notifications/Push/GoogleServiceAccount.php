<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use App\Domain\Support\PublicRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Exchanges a Google service-account key for an OAuth access token.
 *
 * The key file is read from disk at the path the environment names and is never copied into
 * configuration, a database row, a log line or an API response. Only the token derived from
 * it is cached, and only for less than its own lifetime.
 *
 * Signing is done here with openssl rather than by pulling in Google's SDK: the whole
 * exchange is one signed assertion and one HTTP call, and a dependency that brings its own
 * HTTP stack, its own credential discovery and its own ambient environment lookups is a
 * larger surface than the thing it replaces.
 */
final class GoogleServiceAccount
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    private const CACHE_KEY = 'fcm:access_token';

    public function __construct(private readonly string $keyPath) {}

    /**
     * @return array{project_id: string, client_email: string, private_key: string}
     */
    public function credentials(): array
    {
        if (! is_file($this->keyPath) || ! is_readable($this->keyPath)) {
            throw new RuntimeException('The Firebase service account file is not readable.');
        }

        $decoded = json_decode((string) file_get_contents($this->keyPath), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('The Firebase service account file is not valid JSON.');
        }

        foreach (['project_id', 'client_email', 'private_key'] as $field) {
            if (! isset($decoded[$field]) || ! is_string($decoded[$field]) || $decoded[$field] === '') {
                // The message names the missing field and never the file's contents.
                throw new RuntimeException("The Firebase service account file has no {$field}.");
            }
        }

        return [
            'project_id' => $decoded['project_id'],
            'client_email' => $decoded['client_email'],
            'private_key' => $decoded['private_key'],
        ];
    }

    public function accessToken(): string
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $credentials = $this->credentials();
        $assertion = $this->assertion($credentials);

        $response = Http::asForm()
            ->withOptions(app(PublicRequest::class)->optionsFor(self::TOKEN_ENDPOINT))
            ->timeout(15)
            ->post(self::TOKEN_ENDPOINT, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);

        if (! $response->successful()) {
            // The body can echo the assertion back; only the status is reported.
            throw new RuntimeException("Google refused the service account assertion (HTTP {$response->status()}).");
        }

        $token = $response->json('access_token');
        $expiresIn = (int) ($response->json('expires_in') ?? 3600);

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Google returned no access token.');
        }

        // A minute of headroom, so a token never expires between the check and the call.
        Cache::put(self::CACHE_KEY, $token, max(60, $expiresIn - 60));

        return $token;
    }

    /**
     * @param  array{project_id: string, client_email: string, private_key: string}  $credentials
     */
    private function assertion(array $credentials): string
    {
        $now = CarbonImmutable::now()->getTimestamp();

        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64Url(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_ENDPOINT,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $key = openssl_pkey_get_private($credentials['private_key']);

        if ($key === false) {
            throw new RuntimeException('The Firebase service account private key could not be read.');
        }

        $signature = '';
        $signed = openssl_sign("{$header}.{$claims}", $signature, $key, OPENSSL_ALGO_SHA256);

        if (! $signed) {
            throw new RuntimeException('Signing the service account assertion failed.');
        }

        return "{$header}.{$claims}.".$this->base64Url($signature);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
