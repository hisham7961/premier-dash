<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Platform\IntegrationProvider;
use App\Domain\Support\PublicRequest;
use App\Models\PlatformIntegration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Checking that an ID token really came from Google or Apple — V4-OPS.
 *
 * This is the whole security of federated sign-in. A client posts a string it says is an ID
 * token; if this class is wrong about it, anyone who can craft JSON signs in as anybody.
 *
 * ## Why the signature, and not the payload
 *
 * A JWT is three base64 segments, and the middle one is readable by anybody. The tempting
 * shortcut — decode it, read `sub` and `email`, trust them — is a complete authentication
 * bypass: an attacker writes their own payload naming the owner's subject, signs it with
 * nothing, and this server believes it. So the signature is verified against the provider's
 * published keys, and a token whose `alg` is `none` is refused before anything else happens.
 *
 * Verification is done here rather than by pulling in a provider SDK because the two providers
 * disagree about almost everything except the JWKS format, and because an SDK that silently
 * accepts an unverified token on a network error is a failure mode worth not inheriting.
 *
 * ## Every claim is checked, not just the signature
 *
 * A correctly-signed token for *a different application* is still not a sign-in here. Google
 * will happily issue a valid ID token to any of the millions of OAuth clients that exist, so
 * `aud` must equal this installation's own client ID or a signed token minted for somebody
 * else's app is accepted. Likewise `iss`, `exp` and — for Google — `hd` when the owner has
 * restricted sign-in to one hosted domain.
 *
 * ## What this class does NOT decide
 *
 * It answers *this token is a genuine, current assertion by Google that subject X controls a
 * Google account*. It does not answer who that is here, whether they may sign in, or whether
 * they still owe a second factor. `FederatedSignIn` answers those, and keeping them apart is
 * what stops a verified token from being mistaken for an authorisation.
 */
final class FederatedToken
{
    /**
     * The two issuers Google uses, and Apple's one.
     *
     * Hardcoded on purpose. These are not configuration: an installation that could be pointed
     * at a different issuer could be pointed at an attacker's, and there is no legitimate
     * reason to sign in to Google with a token issued by anything but Google.
     *
     * @var array<string, list<string>>
     */
    private const ISSUERS = [
        IntegrationProvider::GOOGLE_SIGN_IN => ['https://accounts.google.com', 'accounts.google.com'],
        IntegrationProvider::APPLE_SIGN_IN => ['https://appleid.apple.com'],
    ];

    /**
     * Where each provider publishes the public halves of its signing keys.
     *
     * Also hardcoded, and for a stronger reason than the issuers: this is the one outbound
     * request in the sign-in path, and the owner's rule is *"Never automatically authorize
     * arbitrary user-provided URLs."* A configurable JWKS endpoint would let anyone who can
     * write a setting choose the keys this server trusts, which is the same as choosing who
     * may sign in.
     *
     * @var array<string, string>
     */
    private const KEYS = [
        IntegrationProvider::GOOGLE_SIGN_IN => 'https://www.googleapis.com/oauth2/v3/certs',
        IntegrationProvider::APPLE_SIGN_IN => 'https://appleid.apple.com/auth/keys',
    ];

    /**
     * Only RSA with SHA-256 or better. Both providers sign with RS256 today.
     *
     * `none` is absent, which is the point: the algorithm-confusion attack is to take a valid
     * token, change `alg` to `none`, drop the signature and resubmit. A verifier that reads
     * `alg` and acts on it accepts that. A verifier that checks `alg` is in a list it chose
     * does not.
     *
     * HMAC algorithms are absent for the companion attack: `alg: HS256` with the provider's
     * *public* key as the HMAC secret verifies, because the public key is public.
     *
     * @var array<string, string>
     */
    private const ALGORITHMS = [
        'RS256' => OPENSSL_ALGO_SHA256,
        'RS384' => OPENSSL_ALGO_SHA384,
        'RS512' => OPENSSL_ALGO_SHA512,
    ];

    /**
     * How long a provider's key set is kept.
     *
     * Short enough that a rotated-out key stops being accepted within the hour; long enough
     * that a sign-in does not wait on an outbound request. A cache miss during an outage is
     * handled by refusing the sign-in, never by skipping verification.
     */
    private const KEYS_TTL = 3600;

    /**
     * A minute of slack on `exp` and `iat`, for clock skew between this server and the provider.
     *
     * Deliberately small and symmetric. A generous window on `exp` keeps a stolen token usable
     * for longer, and the only thing it buys is tolerance for a badly-set clock.
     */
    private const SKEW = 60;

    /**
     * Verify `$token` as an ID token from `$provider`.
     *
     * @return array{subject: string, email: ?string, email_verified: bool}|null
     *                                                                           The claims this platform will act on, or null when the token is not a genuine,
     *                                                                           current assertion for this installation. A null is never explained to the caller in
     *                                                                           detail: *which* check failed tells somebody probing the endpoint how to get closer.
     */
    public function verify(string $provider, string $token): ?array
    {
        if (! array_key_exists($provider, self::ISSUERS)) {
            return null;
        }

        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return null;
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;

        $header = $this->segment($encodedHeader);
        $payload = $this->segment($encodedPayload);
        $signature = $this->base64($encodedSignature);

        if ($header === null || $payload === null || $signature === null) {
            return null;
        }

        $algorithm = $header['alg'] ?? null;

        if (! is_string($algorithm) || ! array_key_exists($algorithm, self::ALGORITHMS)) {
            return null;
        }

        $key = $this->publicKey($provider, is_string($header['kid'] ?? null) ? $header['kid'] : null);

        if ($key === null) {
            return null;
        }

        // The signature covers the header and the payload exactly as they were transmitted, so
        // it is verified over the raw segments. Re-encoding the decoded payload would produce
        // different bytes and fail for every valid token.
        $verified = openssl_verify(
            $encodedHeader.'.'.$encodedPayload,
            $signature,
            $key,
            self::ALGORITHMS[$algorithm],
        );

        if ($verified !== 1) {
            return null;
        }

        return $this->claims($provider, $payload);
    }

    /**
     * The claims, once the signature is known to be genuine.
     *
     * @param  array<string, mixed>  $payload
     * @return array{subject: string, email: ?string, email_verified: bool}|null
     */
    private function claims(string $provider, array $payload): ?array
    {
        $issuer = $payload['iss'] ?? null;

        if (! is_string($issuer) || ! in_array($issuer, self::ISSUERS[$provider], true)) {
            return null;
        }

        // The check that stops a valid token for somebody else's app. Google's `aud` is a single
        // string; Apple's may be an array when one team has several apps.
        $audience = $payload['aud'] ?? null;
        $expected = $this->clientId($provider);

        if ($expected === null) {
            return null;
        }

        $audiences = is_array($audience) ? $audience : [$audience];

        if (! in_array($expected, array_filter($audiences, is_string(...)), true)) {
            return null;
        }

        $now = time();

        $expiry = $payload['exp'] ?? null;

        if (! is_numeric($expiry) || (int) $expiry + self::SKEW < $now) {
            return null;
        }

        // A token stamped in the future is either a clock problem or a forgery attempt. Checked
        // because `exp` alone would accept one issued for next year.
        $issuedAt = $payload['iat'] ?? null;

        if (is_numeric($issuedAt) && (int) $issuedAt - self::SKEW > $now) {
            return null;
        }

        $subject = $payload['sub'] ?? null;

        if (! is_string($subject) || trim($subject) === '') {
            return null;
        }

        // Google's hosted-domain restriction, when the owner set one. The claim is absent for a
        // personal Google account, so an absent `hd` must fail a configured restriction rather
        // than pass it.
        $domain = $this->hostedDomain($provider);

        if ($domain !== null && ($payload['hd'] ?? null) !== $domain) {
            return null;
        }

        $email = $payload['email'] ?? null;
        $emailVerified = $payload['email_verified'] ?? false;

        return [
            'subject' => $subject,
            'email' => is_string($email) && trim($email) !== '' ? $email : null,

            // Both providers send this as a real boolean or as the string "true". It is carried
            // through for the audit record only: nothing in this platform links or signs in on
            // the strength of an email claim, verified or not.
            'email_verified' => $emailVerified === true || $emailVerified === 'true',
        ];
    }

    /**
     * The public key with this `kid`, from the provider's published set.
     *
     * @return \OpenSSLAsymmetricKey|null
     */
    private function publicKey(string $provider, ?string $kid)
    {
        foreach ($this->keySet($provider) as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }

            // A token that names no `kid` is matched against every key rather than refused:
            // the match is the signature check, and trying each key is what the providers'
            // own libraries do. A token that names one is matched only against that key.
            if ($kid !== null && ($candidate['kid'] ?? null) !== $kid) {
                continue;
            }

            if (($candidate['kty'] ?? null) !== 'RSA') {
                continue;
            }

            $key = $this->rsaKey(
                is_string($candidate['n'] ?? null) ? $candidate['n'] : '',
                is_string($candidate['e'] ?? null) ? $candidate['e'] : '',
            );

            if ($key !== null) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Build an OpenSSL public key from a JWK's modulus and exponent.
     *
     * Hand-assembled because PHP has no `JWK::parse`. The DER encoding below is the standard
     * `SubjectPublicKeyInfo` wrapper around a PKCS#1 `RSAPublicKey`, which is what
     * `openssl_pkey_get_public` reads.
     *
     * @return \OpenSSLAsymmetricKey|null
     */
    private function rsaKey(string $n, string $e)
    {
        $modulus = $this->base64($n);
        $exponent = $this->base64($e);

        if ($modulus === null || $exponent === null || $modulus === '' || $exponent === '') {
            return null;
        }

        $sequence = $this->der(0x30, $this->integer($modulus).$this->integer($exponent));

        $info = $this->der(0x30,
            $this->der(0x30, $this->der(0x06, "\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01")."\x05\x00")
            .$this->der(0x03, "\x00".$sequence)
        );

        $pem = "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode($info), 64, "\n")
            ."-----END PUBLIC KEY-----\n";

        try {
            $key = openssl_pkey_get_public($pem);
        } catch (Throwable) {
            return null;
        }

        return $key === false ? null : $key;
    }

    /**
     * A DER integer: sign bit cleared, because these are unsigned.
     */
    private function integer(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");

        if ($bytes === '') {
            $bytes = "\x00";
        }

        if (ord($bytes[0]) > 0x7F) {
            $bytes = "\x00".$bytes;
        }

        return $this->der(0x02, $bytes);
    }

    /**
     * A DER tag-length-value, with the long form for anything over 127 bytes.
     */
    private function der(int $tag, string $value): string
    {
        $length = strlen($value);

        if ($length < 0x80) {
            return chr($tag).chr($length).$value;
        }

        $bytes = ltrim(pack('N', $length), "\x00");

        return chr($tag).chr(0x80 | strlen($bytes)).$bytes.$value;
    }

    /**
     * The provider's published keys, cached.
     *
     * A failed fetch returns an empty set, which refuses the sign-in. It must never fall back to
     * a stale-but-expired set or to skipping verification: "the key server is down" is a reason
     * to ask somebody for their password, not a reason to believe an unverified token.
     *
     * @return array<int, mixed>
     */
    private function keySet(string $provider): array
    {
        $keys = Cache::remember(
            "auth.federated.jwks.{$provider}",
            self::KEYS_TTL,
            function () use ($provider): array {
                try {
                    $response = Http::withOptions(app(PublicRequest::class)->optionsFor(self::KEYS[$provider]))
                        ->timeout(5)->retry(2, 200)->get(self::KEYS[$provider]);
                } catch (Throwable) {
                    return [];
                }

                if (! $response->successful()) {
                    return [];
                }

                $keys = $response->json('keys');

                return is_array($keys) ? $keys : [];
            },
        );

        // An empty set is not cached as the answer for an hour: the next sign-in should try
        // again rather than be refused until the TTL lapses.
        if ($keys === []) {
            Cache::forget("auth.federated.jwks.{$provider}");
        }

        return is_array($keys) ? $keys : [];
    }

    /**
     * This installation's own client ID for the provider — the value `aud` must equal.
     *
     * Read through `isLive()`, so a provider the owner has configured but not enabled verifies
     * nothing. A disabled integration answering tokens would mean turning the button off in the
     * dashboard left the sign-in route working.
     */
    private function clientId(string $provider): ?string
    {
        return $this->integration($provider)?->publicValue('client_id');
    }

    private function hostedDomain(string $provider): ?string
    {
        return $this->integration($provider)?->publicValue('hosted_domain');
    }

    private function integration(string $provider): ?PlatformIntegration
    {
        $row = PlatformIntegration::query()->where('provider', $provider)->first();

        return $row?->isLive() === true ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function segment(string $segment): ?array
    {
        $decoded = $this->base64($segment);

        if ($decoded === null) {
            return null;
        }

        try {
            $value = json_decode($decoded, true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        return is_array($value) ? $value : null;
    }

    /**
     * Strict base64url. `strtr` plus `base64_decode` in loose mode would accept a segment with
     * characters that do not belong in one, which is how two different strings end up decoding
     * to the same bytes.
     */
    private function base64(string $value): ?string
    {
        $padded = strtr($value, '-_', '+/');
        $padding = strlen($padded) % 4;

        if ($padding > 0) {
            $padded .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($padded, true);

        return $decoded === false ? null : $decoded;
    }
}
