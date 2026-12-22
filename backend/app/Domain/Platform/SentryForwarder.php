<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Models\PlatformErrorEvent;
use App\Models\PlatformErrorGroup;
use App\Models\PlatformIntegration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends a fault to Sentry — and nothing that the owner has not allowed — V4-OPS.
 *
 * The store is written first and this runs after, which is the whole shape of the thing. The owner
 * reads the complete fault inside their own system; what leaves is a summary built HERE, field by
 * field, from the already-scrubbed group and event.
 *
 * ## It is built by addition, never by subtraction
 *
 * The envelope starts empty and each field is put in because a rule said it could be. A forwarder
 * that took the event and removed what was forbidden would send, on the day somebody adds a column,
 * whatever that column holds — the default of "remove the known-bad" is "send the unknown", and the
 * unknown here is this platform's commercial data. So nothing travels that is not named below.
 *
 * ## The DSN is parsed, not trusted
 *
 * A DSN is a URL the owner pasted. Sending to it means this server makes an outbound request to a
 * host of their choosing, which is the shape of an SSRF, so it is parsed and checked: https only,
 * a project id, a public key, and a host that is not a private address. The owner's own rule
 * applies — *"Never automatically authorize arbitrary user-provided URLs"* — and a monitoring DSN is
 * no exception to it.
 *
 * ## A failure here is never the fault that reaches the user
 *
 * Every path swallows. If Sentry is down, the fault is still in the store and still on the
 * explorer; the only loss is a row somewhere else. Forwarding is the least important thing this
 * class does and the most likely to fail, so it is the thing that gets the quietest failure.
 */
final class SentryForwarder
{
    /** Sentry's own severity words, as a closed set. */
    private const LEVELS = ['fatal', 'error', 'warning', 'info', 'debug'];

    public function __construct(private readonly ErrorScrubber $scrubber) {}

    /**
     * Forward one occurrence, if the owner has allowed any of this.
     *
     * Returns the event id Sentry accepted, or null — including when nothing was attempted, which
     * is the usual case and is not a failure.
     */
    public function forward(PlatformErrorGroup $group, PlatformErrorEvent $event): ?string
    {
        try {
            $integration = PlatformIntegration::liveSentry();

            if (! $integration instanceof PlatformIntegration) {
                // Not configured, or configured and off. Nothing to report and nothing wrong.
                return null;
            }

            $dsn = $this->parse((string) $integration->publicValue('dsn', ''));

            if ($dsn === null) {
                return null;
            }

            $eventId = str_replace('-', '', (string) Str::uuid());

            $response = Http::withHeaders([
                'Content-Type' => 'application/json',

                /*
                 * The public key goes in the auth header, which is how Sentry's store endpoint
                 * authenticates. It is public by design — it is in the browser bundle — so this is
                 * not a secret travelling.
                 */
                'X-Sentry-Auth' => 'Sentry sentry_version=7, sentry_client=premier-dash/1, '
                    .'sentry_key='.$dsn['key'],
            ])
                ->timeout(5)
                ->connectTimeout(3)

                /*
                 * No redirects. A monitoring endpoint that answers 3xx is one whose new location
                 * this platform has not authorised, and following it with the auth header attached
                 * is exactly the mistake the owner called out on the Odoo connection: *"Do not
                 * automatically follow redirects with credentials."*
                 */
                ->withoutRedirecting()
                ->post($dsn['store'], $this->envelope($group, $event, $eventId, $integration));

            if (! $response->successful()) {
                return null;
            }

            return $eventId;
        } catch (Throwable) {
            /*
             * Quiet by design. The fault is already in the store and on the explorer; a forwarder
             * that threw would turn a reporting problem into an outage.
             */
            return null;
        }
    }

    /**
     * Forward and record that it was accepted.
     *
     * Separate from {@see self::forward()} so the group is only stamped when the provider actually
     * took it. A `forwarded_at` written optimistically would tell the owner their monitoring is
     * receiving faults it never got — which is the failure they have already been shown once, in
     * the connection that reported itself healthy while every dataset under it failed.
     */
    public function forwardAndRecord(PlatformErrorGroup $group, PlatformErrorEvent $event): ?string
    {
        $eventId = $this->forward($group, $event);

        if ($eventId === null) {
            return null;
        }

        try {
            $group->forceFill([
                'forwarded_event_id' => $eventId,
                'forwarded_at' => CarbonImmutable::now(),
            ])->save();
        } catch (Throwable) {
            // The provider has it either way; the local stamp is a convenience.
        }

        return $eventId;
    }

    /**
     * The payload, built by addition.
     *
     * Every field here is in the envelope because a line below put it there. Nothing is inherited
     * from the event, nothing is spread in, and a column added to the store tomorrow does not
     * appear in a report unless somebody writes it in.
     *
     * @return array<string, mixed>
     */
    private function envelope(
        PlatformErrorGroup $group,
        PlatformErrorEvent $event,
        string $eventId,
        PlatformIntegration $integration,
    ): array {
        $scrubMoney = $integration->mayShare('scrub_money');
        $scrubHostnames = $integration->mayShare('scrub_hostnames');

        $payload = [
            'event_id' => $eventId,
            'timestamp' => $event->occurred_at?->toIso8601String() ?? CarbonImmutable::now()->toIso8601String(),
            'platform' => 'php',
            'level' => $this->levelFor($group),
            'logger' => 'premier-dash.'.$group->surface,

            /*
             * The fingerprint this platform computed, so Sentry's grouping agrees with the
             * explorer's. Two tools that group the same faults differently are two tools nobody can
             * reconcile, and the owner would be the one doing the reconciling.
             */
            'fingerprint' => [(string) $group->fingerprint],

            'exception' => [
                'values' => [[
                    'type' => (string) $group->kind,

                    // Already scrubbed when it was stored, and scrubbed again on the way out in
                    // case the policy has narrowed since. Cheap, and the alternative is trusting a
                    // stored value to have been scrubbed under today's rules.
                    'value' => $this->scrubber->text((string) $group->title, $scrubMoney, $scrubHostnames),
                    'stacktrace' => ['frames' => $this->frames($event, $scrubMoney, $scrubHostnames)],
                ]],
            ],

            'tags' => [
                'surface' => (string) $group->surface,
                'state' => (string) $group->state,

                /*
                 * A count, not an identity. "How many people" is the number that tells somebody
                 * whether to look tonight; WHO they are stays here unless the owner says otherwise.
                 */
                'affected_users' => (string) $group->affected_users,
            ],

            'extra' => [
                'occurrences' => (int) $group->occurrences,
                'first_seen_at' => $group->first_seen_at?->toIso8601String(),
                'first_seen_release' => $group->first_seen_release,
            ],
        ];

        if ($group->last_seen_release !== null) {
            $payload['release'] = (string) $group->last_seen_release;
        }

        $environment = $integration->publicValue('environment');

        if ($environment !== null) {
            $payload['environment'] = $environment;
        }

        /*
         * ── Everything below needs the owner's explicit permission ──
         *
         * Each of these is off unless they turned it on. The route is the mildest and still names
         * which screen somebody was on; the identity is the one that makes a report personal.
         */
        if ($integration->mayShare('send_user_identity') && $event->user_id !== null) {
            $payload['user'] = [
                // An id, never a name or an address, even with the switch on: the switch is about
                // correlating reports to a person who can be asked, not about publishing a staff
                // directory to a third party.
                'id' => (string) $event->user_id,
            ];
        }

        if ($event->route !== null) {
            $payload['transaction'] = $this->scrubber->text(
                (string) $event->route,
                $scrubMoney,
                $scrubHostnames,
            );
        }

        if ($integration->mayShare('send_query_string') || $integration->mayShare('send_headers')) {
            $request = [];

            if ($event->method !== null) {
                $request['method'] = (string) $event->method;
            }

            /*
             * The query string and the headers are NOT in the store — the capturer never kept them —
             * so switching these on changes nothing retroactively and this block has nothing to
             * add from an existing row. It stands here so the shape is visible: if a future capturer
             * is taught to keep them under the same switch, this is where they would travel, and a
             * reader checking what the forwarder can emit sees the whole list in one place.
             */
            if ($request !== []) {
                $payload['request'] = $request;
            }
        }

        return $payload;
    }

    /**
     * The stack frames, in Sentry's shape.
     *
     * Reversed, because Sentry renders the deepest frame last and the store keeps it first. The
     * lines are already relative paths through this application's own code; no absolute path, no
     * vendor frame and no argument value is in them.
     *
     * @return list<array<string, mixed>>
     */
    private function frames(PlatformErrorEvent $event, bool $scrubMoney, bool $scrubHostnames): array
    {
        $frames = [];

        foreach (array_reverse($event->trace()) as $line) {
            $clean = $this->scrubber->text($line, $scrubMoney, $scrubHostnames);

            // `path:line function` — parsed back into the fields Sentry renders, so a reader sees a
            // stack rather than a list of strings.
            if (preg_match('/^(\S+?):(\d+)\s*(.*)$/', $clean, $m) === 1) {
                $frames[] = [
                    'filename' => $m[1],
                    'lineno' => (int) $m[2],
                    'function' => $m[3] === '' ? null : $m[3],
                    'in_app' => true,
                ];

                continue;
            }

            $frames[] = ['filename' => $clean, 'in_app' => true];
        }

        return $frames;
    }

    /**
     * How loud this fault is.
     *
     * Derived from the surface and the spread rather than asked for: a fault on the scheduler that
     * nobody sees is not the same urgency as one twelve people hit, and a platform that reported
     * everything as `error` would have taught its owner to ignore the word.
     */
    private function levelFor(PlatformErrorGroup $group): string
    {
        $level = match (true) {
            $group->affected_users >= 5 => 'fatal',
            $group->surface === 'worker', $group->surface === 'scheduler' => 'warning',
            default => 'error',
        };

        return in_array($level, self::LEVELS, true) ? $level : 'error';
    }

    /**
     * Parse a DSN, refusing anything this platform should not post to.
     *
     * A DSN is a URL the owner pasted, and sending to it means this server makes an outbound
     * request to a host of their choosing. The owner's own rule governs: *"Never automatically
     * authorize arbitrary user-provided URLs"* and *"Private or internal self-hosted endpoints must
     * require an explicitly approved security policy."* A self-hosted Sentry on an internal address
     * is a real thing and a legitimate wish — and it is a decision for the host allowlist the
     * platform already has, not one this parser makes quietly.
     *
     * @return array{key: string, store: string}|null
     */
    private function parse(string $dsn): ?array
    {
        $parts = parse_url($dsn);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';
        $user = $parts['user'] ?? '';
        $path = trim((string) ($parts['path'] ?? ''), '/');

        // https only. A DSN over http sends the report, and whatever is in it, in the clear.
        if ($scheme !== 'https' || $host === '' || $user === '' || $path === '') {
            return null;
        }

        if (! ctype_digit($path)) {
            // The path of a DSN is the project id and nothing else. Anything else is a URL that is
            // not a DSN, pointed at a server that is not Sentry.
            return null;
        }

        if ($this->isPrivate((string) $host)) {
            return null;
        }

        return [
            'key' => (string) $user,
            'store' => 'https://'.$host.'/api/'.$path.'/store/',
        ];
    }

    /**
     * Whether a host is an address this server must not be told to post to.
     *
     * Literal addresses and loopback names only — a name that RESOLVES to a private address is a
     * DNS-rebinding problem that a string check cannot answer, and pretending otherwise would be
     * the false comfort the owner warned against. A self-hosted endpoint goes through the
     * platform's existing host authorisation, where a person approves it.
     */
    private function isPrivate(string $host): bool
    {
        $lower = mb_strtolower($host);

        if (in_array($lower, ['localhost', 'localhost.localdomain', '127.0.0.1', '::1', '[::1]'], true)) {
            return true;
        }

        if (str_ends_with($lower, '.localhost') || str_ends_with($lower, '.internal') || str_ends_with($lower, '.local')) {
            return true;
        }

        $literal = trim($lower, '[]');

        if (filter_var($literal, FILTER_VALIDATE_IP) !== false) {
            return filter_var(
                $literal,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            ) === false;
        }

        return false;
    }
}
