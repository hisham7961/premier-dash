<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Odoo\Exceptions\OdooTransportException;
use App\Domain\Odoo\OdooSetupGuide;

/**
 * What went wrong with a synchronisation, in words an owner can act on.
 *
 * Every failure this platform records already carries a machine token — `auth`, `unsafe_host`,
 * `invalid_field`, `circuit_open` — written to `sync_checkpoints.last_error_code`,
 * `sync_errors.error_code` and `sync_jobs.stage`. Those tokens are exact and they are the right
 * thing to store. What they are not is an answer: an owner looking at thirty datasets that all
 * failed learns from `unsafe_host` only that something called a host is unsafe, and nothing at all
 * about which of the eleven setup steps they have not done.
 *
 * This class is the one place that turns a token into three things: whether it will happen again
 * on the next attempt however many times it is tried, what it means, and what to do about it. Each
 * is stated once and in both languages, so the handset, the dashboard and the console cannot
 * disagree about what a failure means — which they did, by each writing its own sentence.
 *
 * ## Permanent against transient, and why it decides retries
 *
 * A configuration error does not get better by being asked again. A host nobody has approved is
 * not approved on the second attempt or the thirtieth, and a scheduler that keeps trying turns one
 * unanswered question into a log nobody can read. So `PERMANENT` is not advice: it is what
 * `RunOdooSyncCycle` reads to decide whether to queue anything at all, and what
 * `SyncCheckpoint::isDue()` already reads under its older name `deterministic`.
 *
 * The categories here are deliberately wider than the exception classes that produce them, because
 * the useful distinction is not always the one the code throws. Every transport failure — a name
 * that does not resolve, a connection refused, a certificate that does not verify and a request
 * that genuinely ran out of time — reached this platform as one Guzzle exception and was reported
 * as a timeout, and those four send an owner to four different places.
 * {@see OdooTransportException} tells them apart; this says what each
 * one means.
 *
 * ## What is deliberately not here
 *
 * A sentence naming the host, the database, the key or anything Odoo said about a record. The
 * corrective actions are written to be true of any account, because they are read on a screen, put
 * in a log and shown to whoever is helping. The particulars stay in the sanitised fields beside
 * them, which have their own redaction.
 */
final class SyncFailure
{
    /** It will fail the same way next time: a person has to change something. */
    public const PERMANENT = 'permanent';

    /** It may well work on the next attempt, so the schedule is the remedy. */
    public const TRANSIENT = 'transient';

    /**
     * Every failure the platform can record, and what it is.
     *
     * The key is the token stored against the failure. The value says whether it is permanent,
     * and which step of {@see OdooSetupGuide} answers it where one does — a category that names a
     * setup step is one the guided setup can walk somebody through, and the clients offer that
     * step's own action rather than a sentence telling the owner to go and find it.
     *
     * Ordered by where the failure happens: before a request is sent, while sending it, in what
     * Odoo answered, and in what this platform did with the answer.
     *
     * @var array<string, array{0: string, 1: ?string}>
     */
    public const CATEGORIES = [
        // ── Before anything is sent ────────────────────────────────────────────────────
        'not_configured' => [self::PERMANENT, OdooSetupGuide::CREDENTIAL],
        'unsafe_host' => [self::PERMANENT, OdooSetupGuide::HOST_AUTHORIZED],
        'host_not_approved' => [self::PERMANENT, OdooSetupGuide::HOST_APPROVED],
        // Authorising it changes nothing: the address itself has to be another one.
        'address_not_public' => [self::PERMANENT, null],
        // The way inside of this one account: not allowed by the server, not opened yet, leading elsewhere now, closed.
        'private_destination_off' => [self::PERMANENT, null],
        'private_destination_not_approved' => [self::PERMANENT, OdooSetupGuide::HOST_AUTHORIZED],
        'private_destination_changed' => [self::PERMANENT, OdooSetupGuide::HOST_AUTHORIZED],
        'private_destination_revoked' => [self::PERMANENT, OdooSetupGuide::HOST_AUTHORIZED],
        'forbidden_method' => [self::PERMANENT, null],
        'circuit_open' => [self::TRANSIENT, null],

        // ── Getting there ─────────────────────────────────────────────────────────────
        'dns_failure' => [self::PERMANENT, null],
        'tls_failure' => [self::PERMANENT, null],
        'connection_refused' => [self::TRANSIENT, null],
        'timeout' => [self::TRANSIENT, null],
        'network_failure' => [self::TRANSIENT, null],

        // ── What Odoo answered ────────────────────────────────────────────────────────
        'auth' => [self::PERMANENT, OdooSetupGuide::CREDENTIAL],
        'database_unknown' => [self::PERMANENT, OdooSetupGuide::DATABASE_NAME],
        'permission' => [self::PERMANENT, null],
        'company_scope' => [self::PERMANENT, OdooSetupGuide::COMPANIES_SELECTED],
        'rate_limit' => [self::TRANSIENT, null],
        'server_busy' => [self::TRANSIENT, null],
        'server_unavailable' => [self::TRANSIENT, null],
        'unavailable' => [self::TRANSIENT, null],
        // The server answered, with something that is not a result. Each one used to become a
        // fabricated answer — nought records, an empty page, an empty field map.
        /*
         * §P2's four redirects, each pointing at a different step. "A redirect" was one category
         * and one piece of advice, and the advice was wrong for two of the three real causes: an
         * owner told to reissue a key when Odoo is asking which database to use will reissue keys
         * for ever. {@see \App\Domain\Odoo\Support\RedirectDestination} reads the `Location`
         * and says which this is.
         */
        'redirect_to_login' => [self::PERMANENT, OdooSetupGuide::CREDENTIAL],
        'redirect_to_database_selector' => [self::PERMANENT, OdooSetupGuide::DATABASE_NAME],
        'redirect_to_another_host' => [self::PERMANENT, OdooSetupGuide::HOST_AUTHORIZED],
        'redirect_elsewhere' => [self::PERMANENT, OdooSetupGuide::CREDENTIAL],
        'redirect_without_a_destination' => [self::PERMANENT, OdooSetupGuide::HOST_AUTHORIZED],
        // Kept: rows written before the destination was read still carry it, and a category a
        // stored row names and this table does not is an error nobody can explain.
        'redirected' => [self::PERMANENT, OdooSetupGuide::CREDENTIAL],
        // The other protocol's shape, which used to become an empty page the same way.
        'jsonrpc_envelope' => [self::PERMANENT, OdooSetupGuide::HOST_AUTHORIZED],
        'not_a_jsonrpc_reply' => [self::PERMANENT, OdooSetupGuide::HOST_AUTHORIZED],
        'not_an_xmlrpc_reply' => [self::PERMANENT, OdooSetupGuide::HOST_AUTHORIZED],
        'not_a_field_map' => [self::PERMANENT, null],
        'not_a_count' => [self::PERMANENT, null],
        'not_a_page' => [self::PERMANENT, null],
        // The address, the name of the database and the version all end here, and the account's own
        // form is where each of them is put right.
        'endpoint_missing' => [self::PERMANENT, OdooSetupGuide::DATABASE_NAME],
        // An older Odoo asked in the newest protocol. No step of the guide: the protocol has its own card.
        'protocol_not_there' => [self::PERMANENT, null],
        'invalid_field' => [self::PERMANENT, OdooSetupGuide::CAPABILITIES],
        'invalid_order' => [self::PERMANENT, null],
        'invalid_domain' => [self::PERMANENT, null],
        'odoo_orm_error' => [self::PERMANENT, null],
        'odoo_server_error' => [self::PERMANENT, null],
        // The same over the two older protocols, which do not say whether asking again could help.
        'odoo_error' => [self::TRANSIENT, null],

        // ── What the server turned out to have, before a dataset is asked for ──────────
        'capability_empty' => [self::TRANSIENT, OdooSetupGuide::CAPABILITIES],
        'missing_required_fields' => [self::PERMANENT, OdooSetupGuide::CAPABILITIES],
        'invalid_domain_field' => [self::PERMANENT, OdooSetupGuide::CAPABILITIES],
        'invalid_order_field' => [self::PERMANENT, OdooSetupGuide::CAPABILITIES],

        // ── What this platform did with it ────────────────────────────────────────────
        'mapping' => [self::PERMANENT, null],
        // This platform's own fault, and the distinction matters for retries: a bug does not get
        // better by being asked again, and a lock might.
        'internal_error' => [self::PERMANENT, null],
        'unencodable_argument' => [self::PERMANENT, null],
        'mirror_write_failed' => [self::TRANSIENT, null],
        'unknown' => [self::TRANSIENT, null],
    ];

    /**
     * What is wrong with the account and not with one of its datasets: until it is gone, nothing at
     * all is read. Everything else in the table was answered to somebody who had been let in.
     *
     * @var list<string>
     */
    private const OF_THE_ACCOUNT = [
        'not_configured', 'unsafe_host', 'host_not_approved', 'address_not_public', 'circuit_open',
        'private_destination_off', 'private_destination_not_approved', 'private_destination_changed', 'private_destination_revoked',
        'dns_failure', 'tls_failure', 'connection_refused', 'timeout', 'network_failure',
        'auth', 'database_unknown', 'company_scope',
        'rate_limit', 'server_busy', 'server_unavailable', 'unavailable',
        'redirect_to_login', 'redirect_to_database_selector', 'redirect_to_another_host',
        'redirect_elsewhere', 'redirect_without_a_destination', 'redirected',
        'jsonrpc_envelope', 'not_a_jsonrpc_reply', 'not_an_xmlrpc_reply', 'endpoint_missing', 'protocol_not_there',
    ];

    /**
     * The categories that mean *the account is not set up*, in the order an owner meets them.
     *
     * Separated because they have a remedy the others do not: the guided setup. A failure in this
     * list is not a fault in Odoo, in the network or in this platform — it is a step nobody has
     * done yet, and saying so is more useful than any diagnosis.
     *
     * @return list<string>
     */
    public static function setupCategories(): array
    {
        return array_keys(array_filter(
            self::CATEGORIES,
            static fn (array $entry): bool => $entry[1] !== null,
        ));
    }

    public static function known(string $category): bool
    {
        return isset(self::CATEGORIES[$category]);
    }

    /**
     * Whether this failure will happen again however many times it is tried.
     *
     * An unknown token answers *transient*, which is the safe direction: a failure nobody has
     * classified is retried, and a retry costs a request. Answering *permanent* would stop a
     * schedule for a reason nobody has written down.
     */
    public static function isPermanent(?string $category): bool
    {
        return $category !== null
            && (self::CATEGORIES[$category][0] ?? self::TRANSIENT) === self::PERMANENT;
    }

    /** Whether this says something about the whole account, and not only about the dataset it was met on. */
    public static function isOfTheAccount(?string $category): bool
    {
        return in_array($category, self::OF_THE_ACCOUNT, true);
    }

    /** The setup step that answers this failure, where the guided setup has one. */
    public static function setupStep(?string $category): ?string
    {
        return $category === null ? null : (self::CATEGORIES[$category][1] ?? null);
    }

    /**
     * One failure, said in full: what it is, whether it recurs, and what to do.
     *
     * The sentences come from `lang/{en,ar}/odoo.php` rather than from this file, because they are
     * read by people and are edited as prose. An unknown category still answers — with the
     * unknown entry's own words and no invented reassurance — so a token this class has never seen
     * reaches a screen as "something failed and we cannot say what" rather than as a blank.
     *
     * @return array{category: string, permanent: bool, title: array{en: string, ar: string}, fix: array{en: string, ar: string}, setup_step: ?string}
     */
    public static function describe(?string $category): array
    {
        $key = $category !== null && self::known($category) ? $category : 'unknown';

        return [
            'category' => $key,
            'permanent' => self::isPermanent($key),
            'title' => [
                'en' => (string) trans('odoo.failure.'.$key.'.title', [], 'en'),
                'ar' => (string) trans('odoo.failure.'.$key.'.title', [], 'ar'),
            ],
            'fix' => [
                'en' => (string) trans('odoo.failure.'.$key.'.fix', [], 'en'),
                'ar' => (string) trans('odoo.failure.'.$key.'.fix', [], 'ar'),
            ],
            'setup_step' => self::setupStep($key),
        ];
    }
}
