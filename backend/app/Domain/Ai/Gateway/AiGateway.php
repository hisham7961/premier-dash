<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

use App\Domain\Support\PrivateHost;
use App\Domain\Support\ReservedHosts;
use Carbon\CarbonImmutable;

/**
 * The model gateway: where it is, how to reach it, and whether it may be reached at all.
 *
 * Premier talks to exactly one thing when it talks to a language model: a LiteLLM proxy of
 * its own, bound to the loopback interface of the machine the application runs on and
 * published to nothing. Provider keys live inside that proxy. The application holds one
 * virtual key for it and never sees a provider credential, which is the whole point of
 * putting a gateway there: a key that is not in the application cannot leak out of the
 * application.
 *
 * This class is the only place that reads that configuration, so the address cannot be
 * written down twice and drift. It guards four things.
 *
 * **1. No key reaches a browser or a handset.** `key()` is server-side only. `mask()` is the
 * one form fit for a screen — the last four characters, behind a fixed number of dots, so
 * the real length is not published either.
 *
 * **2. Four states, kept apart.** *Not configured*, *configured*, *connection checked*, and
 * *a model has actually generated something* are four different facts. Collapsing the first
 * two makes a screen claim a gateway works when nothing has ever been asked of it; collapsing
 * the last two makes it claim a model is verified because a catalogue listed it. The brief
 * forbids both. Every check is bound to a fingerprint of the configuration it passed
 * against, so changing the address or the key silently invalidates it — a green tick earned
 * by a different gateway is not evidence about this one.
 *
 * **3. Nothing is reached that was not configured.** A URL the application is about to call
 * must match the configured gateway in scheme, host and port, must name a host that only a
 * private network can reach ({@see PrivateHost}), and must not be a port that belongs to some
 * other piece of infrastructure. Redirects are never followed, so a `302` from the gateway
 * cannot send the request somewhere this guard never saw.
 *
 * **4. The dashboard does not depend on any of it.** Every method here answers without a
 * network call. An unconfigured, disabled or unreachable gateway makes the AI unavailable
 * and changes nothing else about the product.
 */
final class AiGateway
{
    /**
     * Loopback ports that belong to infrastructure, not to a model gateway.
     *
     * The loopback exception exists for one service. Without this list it would also let a
     * connection check be pointed at the database, the cache or the container daemon on the
     * same host and report back whether each answered — turning a diagnostic into a port
     * scanner for whoever can reach the settings screen.
     *
     * @var list<int>
     */
    public const SENSITIVE_PORTS = [
        22, 23, 25, 111, 135, 139, 445,          // remote administration and file sharing
        1433, 1521, 3306, 5432, 27017, 6379,     // databases and Redis
        9200, 9300, 11211, 5672, 15672, 2379,    // search, cache, queues, etcd
        2375, 2376, 8500, 8200,                  // Docker, Consul, Vault
    ];

    /** The address as configured, without a trailing slash, or '' when unset. */
    public static function baseUrl(): string
    {
        return rtrim(AiSettings::string(AiSettings::URL), '/');
    }

    /**
     * The gateway's virtual key — for server-side use only.
     *
     * Never pass the return value of this into a view, a JSON response, a log line or an
     * exception message. `mask()` exists for every one of those.
     */
    public static function key(): string
    {
        return AiSettings::string(AiSettings::KEY);
    }

    /**
     * What a screen may show.
     *
     * The dots are a fixed count whatever the key's length: how long a secret is, is itself
     * a fact about the secret, and there is no reason to publish it.
     */
    public static function mask(): string
    {
        $key = self::key();

        if ($key === '') {
            return '';
        }

        return mb_strlen($key) <= 4 ? '••••' : '••••••••'.mb_substr($key, -4);
    }

    /**
     * Does this look like a LiteLLM key at all?
     *
     * LiteLLM's own keys start `sk-`. This is not validation — only the gateway can say
     * whether a key works — it is a guard for the key already saved: a browser's autofill
     * will happily drop the person's own login password into a field like this one, and
     * without the check the working key is replaced by it without a word.
     */
    public static function looksLikeKey(string $key): bool
    {
        $key = trim($key);

        return str_starts_with($key, 'sk-') && mb_strlen($key) > 3;
    }

    /** Address and key both saved. Says nothing about whether either works. */
    public static function configured(): bool
    {
        return self::baseUrl() !== '' && self::key() !== '';
    }

    /** Configured, and the owner has turned the integration on. */
    public static function enabled(): bool
    {
        return self::configured() && AiSettings::bool(AiSettings::ENABLED);
    }

    /**
     * A digest of the configuration in force.
     *
     * Any check recorded against a different digest is not evidence about this gateway. It
     * is an HMAC under the application key rather than a plain hash, so the stored digest
     * cannot be run backwards against a guessed key to confirm it.
     */
    public static function fingerprint(): string
    {
        return substr(
            hash_hmac('sha256', self::baseUrl().'|'.self::key(), (string) config('app.key')),
            0,
            32,
        );
    }

    /** Has a connection check passed against this exact configuration? */
    public static function probePassed(): bool
    {
        return self::configured()
            && AiSettings::bool(AiSettings::PROBE_OK)
            && AiSettings::string(AiSettings::PROBE_FINGERPRINT) === self::fingerprint();
    }

    /** When that check passed, or null when no live check stands. */
    public static function probedAt(): ?string
    {
        $at = AiSettings::string(AiSettings::PROBE_AT);

        return self::probePassed() && $at !== '' ? $at : null;
    }

    /**
     * Has a real model actually produced an answer through this gateway?
     *
     * Separate from the connection check on purpose. A gateway that answers `/health` has
     * proved that it is running, not that a model behind it will generate anything — and the
     * brief refuses to let a model be called verified because a provider's catalogue listed
     * it. Generation costs money, so it happens only when the owner asks for it.
     */
    public static function generationVerified(): bool
    {
        return self::probePassed()
            && AiSettings::bool(AiSettings::GENERATION_OK)
            && AiSettings::string(AiSettings::GENERATION_FINGERPRINT) === self::fingerprint();
    }

    public static function generatedAt(): ?string
    {
        $at = AiSettings::string(AiSettings::GENERATION_AT);

        return self::generationVerified() && $at !== '' ? $at : null;
    }

    /** Records that a check passed, against the configuration it passed against. */
    public static function rememberProbe(bool $ok): void
    {
        AiSettings::put(AiSettings::PROBE_OK, $ok);
        AiSettings::put(AiSettings::PROBE_FINGERPRINT, $ok ? self::fingerprint() : '');
        AiSettings::put(AiSettings::PROBE_AT, $ok ? CarbonImmutable::now()->toIso8601String() : '');

        if (! $ok) {
            self::forgetGeneration();
        }
    }

    public static function rememberGeneration(bool $ok): void
    {
        AiSettings::put(AiSettings::GENERATION_OK, $ok);
        AiSettings::put(AiSettings::GENERATION_FINGERPRINT, $ok ? self::fingerprint() : '');
        AiSettings::put(AiSettings::GENERATION_AT, $ok ? CarbonImmutable::now()->toIso8601String() : '');
    }

    public static function forgetGeneration(): void
    {
        AiSettings::put(AiSettings::GENERATION_OK, false);
        AiSettings::put(AiSettings::GENERATION_FINGERPRINT, '');
        AiSettings::put(AiSettings::GENERATION_AT, '');
    }

    /**
     * Why the gateway is not ready, as one sentence in each language — or null when it is.
     *
     * One sentence, read by every screen, so two screens cannot describe the same state
     * differently.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function whyNotReady(): ?array
    {
        if (self::baseUrl() === '') {
            return ['en' => 'The gateway address has not been set.', 'ar' => 'لم يُضبط عنوان البوابة.'];
        }

        if (self::key() === '') {
            return ['en' => 'The gateway key has not been saved.', 'ar' => 'لم يُحفظ مفتاح البوابة.'];
        }

        if (! AiSettings::bool(AiSettings::ENABLED)) {
            return ['en' => 'The AI integration is switched off.', 'ar' => 'تكامل الذكاء الاصطناعي مُطفأ.'];
        }

        if (! self::probePassed()) {
            return [
                'en' => 'The connection to the gateway has not been checked since it was last configured.',
                'ar' => 'لم يُفحص الاتصال بالبوابة منذ آخر تغيير في الإعداد.',
            ];
        }

        return null;
    }

    /** An absolute URL inside the gateway for a relative path. */
    public static function url(string $path): string
    {
        return self::baseUrl().'/'.ltrim($path, '/');
    }

    /** Connect and read timeouts, clamped so a mistyped setting cannot hang a worker. */
    public static function timeouts(): array
    {
        return [
            'connect' => AiSettings::int(AiSettings::CONNECT_TIMEOUT, 3, 1, 30),
            'read' => AiSettings::int(AiSettings::READ_TIMEOUT, 60, 1, 300),
        ];
    }

    /**
     * May this URL be called?
     *
     * Five conditions, all of them together:
     *
     * 1. the scheme, host and port match the configured gateway exactly — component by
     *    component, not by string prefix, so another port on the same host is refused;
     * 2. the host is a literal loopback address;
     * 3. it is not a hostname at all, `localhost` included, because a name is resolved again
     *    when the connection is made and that gap is where DNS rebinding lives;
     * 4. the scheme is http or https;
     * 5. the port is not one this machine's other infrastructure listens on.
     *
     * @return array{ok: bool, why: string}
     */
    public static function mayCall(string $url): array
    {
        return self::mayCallFrom(self::baseUrl(), $url);
    }

    /**
     * The same judgement against an address that has not been saved yet.
     *
     * The Control Center calls this before storing a gateway address, so a mistyped or public
     * one is refused while the owner is still looking at the field rather than an hour later,
     * from an answer that failed.
     *
     * @return array{ok: bool, why: string}
     */
    public static function mayCallFrom(string $base, string $url): array
    {
        $base = rtrim(trim($base), '/');

        if ($base === '') {
            return ['ok' => false, 'why' => 'no gateway is configured'];
        }

        $target = @parse_url($url);
        $configured = @parse_url($base);

        if (! is_array($target) || ! is_array($configured)) {
            return ['ok' => false, 'why' => 'the address could not be read'];
        }

        $scheme = mb_strtolower((string) ($target['scheme'] ?? ''));
        $host = (string) ($target['host'] ?? '');
        $port = isset($target['port']) ? (int) $target['port'] : ($scheme === 'https' ? 443 : 80);

        if (! in_array($scheme, ['http', 'https'], true)) {
            return ['ok' => false, 'why' => 'only http and https are allowed'];
        }

        $configuredScheme = mb_strtolower((string) ($configured['scheme'] ?? ''));
        $configuredPort = isset($configured['port'])
            ? (int) $configured['port']
            : ($configuredScheme === 'https' ? 443 : 80);

        $sameTarget = $scheme === $configuredScheme
            && $host === (string) ($configured['host'] ?? '')
            && $port === $configuredPort;

        if (! $sameTarget) {
            return ['ok' => false, 'why' => 'that is not the configured gateway'];
        }

        // The real defence is the exact match above: the destination is the gateway the owner configured,
        // scheme, host and port, and redirects are not followed. This is a second, blunter one. A LiteLLM
        // instance holds every provider key the owner owns, and one on the open internet puts the lot
        // behind one password. A service of the same deployment (`http://litellm:4000`) is private too.
        if (! PrivateHost::is($host)) {
            return ['ok' => false, 'why' => 'the gateway must be on a private network'];
        }

        // An address inside that was opened for one Odoo account is that account's alone.
        if (app(ReservedHosts::class)->has($host)) {
            return ['ok' => false, 'why' => 'that address was opened for something else'];
        }

        if (in_array($port, self::SENSITIVE_PORTS, true)) {
            return ['ok' => false, 'why' => 'that port belongs to other infrastructure'];
        }

        return ['ok' => true, 'why' => ''];
    }

    /** The configured port, derived from the address rather than guessed. */
    public static function port(): ?int
    {
        $url = self::baseUrl();

        if ($url === '') {
            return null;
        }

        $port = parse_url($url, PHP_URL_PORT);

        if (is_int($port)) {
            return $port;
        }

        return mb_strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https' ? 443 : 80;
    }

    /**
     * Whether the configured address is on the loopback interface.
     *
     * Not a prohibition — the owner may configure what they like — but a gateway that is not
     * on loopback is a gateway holding every provider key the owner owns, listening on a
     * network. The screen says that out loud rather than leaving it to be noticed.
     */
    public static function isLoopback(): bool
    {
        $host = parse_url(self::baseUrl(), PHP_URL_HOST);

        return is_string($host) && PrivateHost::isLoopback($host);
    }

    /** Is the configured gateway somewhere a public network can reach? Reported, not guessed at. */
    public static function onPrivateNetwork(): bool
    {
        $host = parse_url(self::baseUrl(), PHP_URL_HOST);

        return is_string($host) && PrivateHost::is($host);
    }
}
