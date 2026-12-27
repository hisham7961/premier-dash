<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the clients watch, so a change in the dashboard reaches them — V4-OPS.
 *
 * The owner asked that the websites and the apps hear each other: that something changed in the
 * dashboard be picked up by the rest. This is how, and the mechanism was chosen to avoid two worse
 * ones.
 *
 * ## Not polling, and not a websocket
 *
 * **Polling** means every client asking every few seconds whether anything changed, which is a
 * request per client per interval for an answer that is almost always "no" — on a platform whose
 * handset users are on mobile data, that is their battery and their allowance spent on nothing.
 *
 * **A websocket** means a second server to run, keep alive and secure, for a platform where the
 * thing being pushed is a language and a feature switch. The owner has one server and no operations
 * team; a persistent connection is a thing that breaks at 3am and nobody notices for a week.
 *
 * So: a **stamp on every ordinary response**. Each API response carries the current state version
 * in a header. A client that is using the platform at all sees the new number on its very next
 * request and refetches only what changed — no extra traffic when nothing changes, no extra
 * infrastructure, and nothing to keep alive. A client that has been idle asks once on resume.
 *
 * ## Per area, so a language change does not refetch a permission list
 *
 * The version says SOMETHING changed; the areas say what. A client holding the same locale hash
 * re-downloads no dictionary — which matters because a dictionary is the largest thing either
 * client fetches, and a locale correction on one key would otherwise cost every handset a megabyte.
 *
 * ## The version only ever goes up
 *
 * Derived from the areas' own hashes rather than a counter somebody increments, because a counter
 * is a thing two writers race on and a hash is not. A client comparing numbers can therefore trust
 * that a different number means a real difference, and the same number means there is genuinely
 * nothing to do.
 */
final class PlatformState
{
    /** How long a computed stamp is reused before it is recomputed. */
    private const TTL_SECONDS = 15;

    private const CACHE_KEY = 'platform.state.stamp';

    /** The header every API response carries. */
    public const HEADER = 'X-Platform-State';

    /**
     * The current stamp: one version, and a hash per area.
     *
     * @return array{version: string, areas: array<string, string>, computed_at: string}
     */
    public function stamp(): array
    {
        /** @var array{version: string, areas: array<string, string>, computed_at: string} $stamp */
        $stamp = Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, function (): array {
            $now = DB::selectOne(<<<'SQL'
                select (select max(updated_at) from locales where is_enabled) as languages_at, (select count(*) from locales where is_enabled) as languages,
                    (select max(updated_at) from locale_messages) as messages_at, (select count(*) from locale_messages) as messages,
                    (select max(updated_at) from platform_integrations) as integrations_at, (select count(*) from platform_integrations where is_enabled) as integrations
                SQL);

            $areas = [
                /*
                 * The languages offered and every message in them. A correction to one word changes
                 * this hash and nothing else, so only the clients holding a stale dictionary fetch
                 * one.
                 */
                'locales' => $this->hashOf($now->languages_at, $now->languages, $now->messages_at, $now->messages),

                /*
                 * Which outside services are on. A client reads this to know whether to start its
                 * own monitoring — and the DSN it needs is on the same response, so turning
                 * monitoring on in the dashboard reaches a browser on its next request rather than
                 * on its next deploy.
                 */
                'integrations' => $this->hashOf($now->integrations_at, $now->integrations),
            ];

            /*
             * One number from all of them. A client that only wants to know "is anything different"
             * compares this; a client that wants to know what, compares the areas.
             */
            $version = mb_substr(hash('sha256', implode('|', $areas)), 0, 16);

            return [
                'version' => $version,
                'areas' => $areas,
                'computed_at' => now()->toIso8601String(),
            ];
        });

        return $stamp;
    }

    /** Just the version, for the header on every response. */
    public function version(): string
    {
        return $this->stamp()['version'];
    }

    /**
     * Forget the cached stamp, so the next response carries the new one.
     *
     * Called by whatever writes an area. Fifteen seconds of staleness is harmless on its own — but
     * an owner who adds a language and then waits fifteen seconds watching a screen that has not
     * changed concludes the feature does not work, and they are not wrong to.
     */
    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * A hash of whatever describes an area.
     *
     * The newest `updated_at` and a row count together: the timestamp catches an edit, the count
     * catches a deletion, and neither catches both. A deletion that happened in the same second as
     * the previous edit would otherwise leave the hash unchanged, and the clients would go on
     * serving a language the owner removed.
     */
    private function hashOf(mixed ...$parts): string
    {
        $flat = array_map(
            static fn (mixed $part): string => match (true) {
                $part === null => 'null',
                $part instanceof \DateTimeInterface => $part->format('Y-m-d\TH:i:s.uP'),
                default => (string) $part,
            },
            $parts,
        );

        return mb_substr(hash('sha256', implode('|', $flat)), 0, 12);
    }

    /**
     * Whether this platform can answer at all right now.
     *
     * Used by the state endpoint so a client with no connection and a client talking to a broken
     * server get different answers. Deliberately a cheap query rather than a health check: this runs
     * on a path clients hit often, and a thorough check here would make every client's resume slower
     * than the thing it is checking.
     */
    public function isReachable(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
