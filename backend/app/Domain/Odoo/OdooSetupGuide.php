<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\PrivateNetwork\PrivateDestinations;
use App\Domain\Odoo\Support\AuthorizedHosts;
use App\Models\Company;
use App\Models\OdooAuthorizedHost;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;

/**
 * Where an Odoo account is in its setup, read off the state that already exists.
 *
 * §13's P2, the owner's own words: *"The owner must be able to add supported Odoo accounts directly
 * from the administration interface without editing server environment variables."* Every step of
 * that is already built and reachable — authorising a host, approving it for the account, creating
 * the connection, installing a key, detecting the version and the capabilities, naming a database,
 * testing, discovering the companies, selecting them, activating, synchronising. What was missing
 * was that they were **thirteen separate endpoints and no sequence**: an owner who completed six of
 * them had no way to learn which seventh was next, and an account that was connected, keyed and
 * reading nothing looked broken rather than unfinished.
 *
 * ## It stores nothing, and that is the whole design
 *
 * There is no `setup_step` column and no wizard table. §2 forbids a parallel system, and a stored
 * step is the clearest kind: the moment somebody revokes a host, clears a key or deactivates an
 * account, the stored step is a claim about the past that reads as a claim about the present. So
 * every answer here is **derived** — from `odoo_authorized_hosts`, `odoo_host_approvals`, the
 * connection's own columns, and the `companies` rows that belong to it. Nothing can drift from the
 * truth because nothing is a second copy of it.
 *
 * The consequence worth knowing: the guide moves **backwards** when state is withdrawn. Revoke the
 * host and the account is at step one again, which is the honest reading — nothing it could do
 * afterwards would work.
 *
 * ## Three states per step, not two
 *
 * `done`, `blocked`, `waiting`. A step is **blocked** when something earlier must happen first, and
 * **waiting** when it is this step's turn and nobody has done it. Collapsing those two would make a
 * screen show thirteen identical "to do" rows, which is the thing that made the separate endpoints
 * hard to use in the first place.
 *
 * Optional steps answer `done` when skipped deliberately, with a reason that says it was skipped —
 * {@see self::DATABASE_NAME} is the one, because most Odoo installations need no database header and
 * an owner should not be left looking for a value they do not have.
 *
 * ## Both languages, from the server
 *
 * Each step carries its own key, and the sentence is built at the edge from the `odoo` language files, the
 * way every other refusal in this module is. A guided flow that explained itself in English only
 * would be a guided flow for half of this product's audience.
 */
final class OdooSetupGuide
{
    /** The host is on this installation's allowlist at all. */
    public const HOST_AUTHORIZED = 'host_authorized';

    /** And approved for this particular account, which is the second, narrower question. */
    public const HOST_APPROVED = 'host_approved';

    /** A key is installed and has not expired. */
    public const CREDENTIAL = 'credential';

    /** Optional: the `X-Odoo-Database` header, where the installation needs one. */
    public const DATABASE_NAME = 'database_name';

    /** A live call succeeded, which is also what detects the version. */
    public const CONNECTION_TESTED = 'connection_tested';

    /** What the server was found to expose, model by model. */
    public const CAPABILITIES = 'capabilities';

    /**
     * The required rungs of {@see CapabilityLadder} actually passed.
     *
     * Added after the owner's second account queued thirty datasets and failed every one of them
     * seventy-eight times. Each failure was the same thing — Odoo answering a redirect instead of a
     * field map — and the account had never been shown able to discover a field, read a company or
     * read a record. A live test had returned, so `connection_tested` was satisfied, and that was
     * the whole of the gate.
     *
     * `connection_tested` asks whether a call came back. This asks whether the things a
     * synchronisation needs were established: field discovery, company access and data access. A
     * connection that cannot do those cannot synchronise, and queueing thirty datasets to find out
     * costs two thousand errors and tells the owner nothing the ladder did not already know.
     *
     * It is a prerequisite rather than advice, which is what "stop repeated automatic retries for
     * unresolved configuration or authentication failures" means in this codebase: the retries stop
     * because the cycle never starts, not because a counter somewhere ran out.
     */
    public const CAPABILITIES_VERIFIED = 'capabilities_verified';

    /** The read-only guarantee, confirmed against this server rather than assumed. */
    public const READ_ONLY_VERIFIED = 'read_only_verified';

    /** The companies this account can see. */
    public const COMPANIES_DISCOVERED = 'companies_discovered';

    /** And which of them this installation keeps. */
    public const COMPANIES_SELECTED = 'companies_selected';

    /** Reading live data rather than the demo dataset. */
    public const ACTIVATED = 'activated';

    /** Something has actually come across. */
    public const SYNCHRONISED = 'synchronised';

    /**
     * In order. The order is the dependency: each step is blocked until every step before it is done.
     *
     * @var list<string>
     */
    public const STEPS = [
        self::HOST_AUTHORIZED,
        self::HOST_APPROVED,
        self::CREDENTIAL,
        self::DATABASE_NAME,
        self::CONNECTION_TESTED,
        self::CAPABILITIES_VERIFIED,
        self::CAPABILITIES,
        self::READ_ONLY_VERIFIED,
        self::COMPANIES_DISCOVERED,
        self::COMPANIES_SELECTED,
        self::ACTIVATED,
        self::SYNCHRONISED,
    ];

    public const DONE = 'done';

    /** Its turn, and nobody has done it. */
    public const WAITING = 'waiting';

    /** Something earlier has to happen first. */
    public const BLOCKED = 'blocked';

    /**
     * Steps an installation may finish without doing.
     *
     * Only one, and it earns it: most Odoo installations serve a single database and need no header
     * at all, so demanding a value here would send an owner looking for something that does not
     * exist. It answers `done` either way and says which. An Odoo that is read over one of the two older
     * protocols does ask for it, and there it is open until it is given.
     *
     * @var list<string>
     */
    public const OPTIONAL = [self::DATABASE_NAME];

    /**
     * What a test of the account answers, and what an earlier release did not wait for.
     *
     * An account that was carried over is not held up by these: it was being read already, and the
     * platform puts the questions itself with its next reading. The guide goes on showing them open
     * until they are answered. `AccountCheck` says when the exception ends.
     *
     * @var list<string>
     */
    private const ANSWERED_BY_A_TEST = [self::CONNECTION_TESTED, self::CAPABILITIES_VERIFIED, self::CAPABILITIES, self::READ_ONLY_VERIFIED];

    /**
     * The whole sequence for one account.
     *
     * @return array{
     *     connection_id: int,
     *     host: ?string,
     *     complete: bool,
     *     next: ?string,
     *     done: int,
     *     total: int,
     *     carried_over: bool,
     *     steps: list<array{key: string, state: string, optional: bool, reason: string, action: ?string}>
     * }
     */
    public static function for(OdooConnection $connection): array
    {
        $host = HostApprovals::hostOf((string) $connection->base_url);
        $facts = self::facts($connection, $host);

        $steps = [];
        $blocked = false;
        $next = null;
        $done = 0;

        foreach (self::STEPS as $key) {
            [$isDone, $reason] = $facts[$key];

            $optional = in_array($key, self::OPTIONAL, true);

            if ($isDone) {
                $state = self::DONE;

                // Required steps only. The optional one is `done` the moment the account exists —
                // most installations need no database name — so counting it would have a brand-new
                // account report progress before anybody had done anything.
                if (! $optional) {
                    $done++;
                }
            } elseif ($blocked) {
                // Everything after the first unfinished step. Saying *waiting* for all of them
                // would offer an owner eleven things to do next when there is one.
                $state = self::BLOCKED;
                $reason = 'a_step_before_this_one_is_not_done';
            } else {
                $state = self::WAITING;
                $blocked = true;
                $next = $key;
            }

            $steps[] = [
                'key' => $key,
                'state' => $state,
                'optional' => $optional,
                'reason' => $reason,
                'action' => self::actionFor($key, $reason),
            ];
        }

        return [
            'connection_id' => (int) $connection->id,
            'host' => $host === '' ? null : $host,
            'complete' => $next === null,
            'next' => $next,
            // Required steps, both of them: `done` out of `total` is what a progress line shows,
            // and an optional step in the denominator would make a complete account read as ten of
            // eleven. The optional step still appears in `steps` with its own state.
            'done' => $done,
            'total' => count(self::STEPS) - count(self::OPTIONAL),
            // Read before the last upgrade and still read: what is open below does not stop it.
            'carried_over' => $connection->carried_over_at !== null,
            'steps' => $steps,
        ];
    }

    /**
     * The steps that must be done before a synchronisation may be attempted at all.
     *
     * Everything up to and not including {@see self::SYNCHRONISED}, which is the step a
     * synchronisation *performs*: requiring it would be requiring the thing being asked for.
     *
     * @return list<string>
     */
    public static function prerequisitesOfSynchronisation(): array
    {
        return array_values(array_filter(
            self::STEPS,
            static fn (string $step): bool => $step !== self::SYNCHRONISED,
        ));
    }

    /**
     * The one step standing between this account and a synchronisation, or null if none is.
     *
     * This is the preflight. A synchronisation reads thirty datasets, every one of them through the
     * same host, the same key and the same company scope — so a prerequisite that is not met is not
     * thirty problems, it is one problem thirty times, and the thirty-first thing an owner needs is
     * another failed dataset. The owner reported exactly that: a newly added account, thirty
     * datasets failed, no records, and nothing on the screen saying that the address had not been
     * approved.
     *
     * Every answer here is already on record — {@see self::facts()} reads a column or a table that
     * something else maintains — so the check costs one query and contacts nothing. That matters:
     * a preflight that made a live call would itself fail for the reasons it exists to report.
     *
     * The optional step is skipped: where it is open the account has not signed in either, and that step
     * is reported. A step that is `blocked` rather than `waiting` is not reported: the first unfinished step is the one to do,
     * and naming the three behind it would offer an owner four things to do when there is one.
     *
     * @return array{key: string, reason: string, action: ?string}|null
     */
    public static function blockingSynchronisation(OdooConnection $connection): ?array
    {
        // The demo dataset has no prerequisites to meet. It reads fixtures shipped with this
        // application: no host is contacted, no key is sent, no company is read from anywhere, and
        // every step this guide checks is a fact about reaching an Odoo server. Blocking it would
        // stop the one configuration that is meant to work the moment it is installed.
        //
        // This is not a way round the check. `ACTIVATED` reports a demo account as *not set up*,
        // deliberately and in those words, because an owner looking at demo figures should be told
        // they are demo figures. Whether an account is set up and whether a synchronisation may be
        // attempted are different questions, and this is the second one.
        if ($connection->provider !== 'json2') {
            // Somebody switched it off, and then it is not read either.
            return $connection->is_active ? null : [
                'key' => self::ACTIVATED,
                'reason' => self::SWITCHED_OFF,
                'action' => self::actionFor(self::ACTIVATED, self::SWITCHED_OFF),
            ];
        }

        $host = HostApprovals::hostOf((string) $connection->base_url);
        $facts = self::facts($connection, $host);

        $heldUpBy = $connection->carried_over_at === null
            ? self::prerequisitesOfSynchronisation()
            : array_diff(self::prerequisitesOfSynchronisation(), self::ANSWERED_BY_A_TEST);

        foreach ($heldUpBy as $key) {
            if (in_array($key, self::OPTIONAL, true)) {
                continue;
            }

            [$isDone, $reason] = $facts[$key];

            if (! $isDone) {
                return [
                    'key' => $key,
                    'reason' => $reason,
                    'action' => self::actionFor($key, $reason),
                ];
            }
        }

        return null;
    }

    /**
     * One step and why it is not done, for whoever is told of it away from the guide.
     *
     * In both languages, because what carries it is kept, sent or read by two clients.
     *
     * @return array{step_title: array{en: string, ar: string}, reason_text: array{en: string, ar: string}}
     */
    public static function inWords(string $step, string $reason): array
    {
        $say = static fn (string $key): array => [
            'en' => (string) trans($key, [], 'en'),
            'ar' => (string) trans($key, [], 'ar'),
        ];

        return ['step_title' => $say('odoo.setup.step.'.$step), 'reason_text' => $say('odoo.setup.reason.'.$reason)];
    }

    /**
     * The route that advances each step, so a client offers the action rather than guessing it.
     *
     * Named routes and not URLs: a client resolving them through the OpenAPI document cannot drift
     * from what the router actually serves, and the one step with no action of its own —
     * synchronisation, which the scheduler does — says so by having none.
     *
     * @var array<string, string|null>
     */
    private const ACTIONS = [
        self::HOST_AUTHORIZED => 'api.v1.admin.odoo.hosts.authorize',
        self::HOST_APPROVED => 'api.v1.admin.odoo.host.approve',
        self::CREDENTIAL => 'api.v1.admin.odoo.key.install',
        self::DATABASE_NAME => 'api.v1.admin.odoo.update',
        self::CONNECTION_TESTED => 'api.v1.admin.odoo.test',
        self::CAPABILITIES_VERIFIED => 'api.v1.admin.odoo.test',
        self::CAPABILITIES => 'api.v1.admin.odoo.test',
        self::READ_ONLY_VERIFIED => 'api.v1.admin.odoo.test',
        self::COMPANIES_DISCOVERED => 'api.v1.admin.odoo.test',
        self::COMPANIES_SELECTED => 'api.v1.admin.companies.update',
        self::ACTIVATED => 'api.v1.admin.odoo.provider',
        self::SYNCHRONISED => null,
    ];

    /** Live and switched off, which `is_active` changes and the choice of demo or server does not. */
    private const SWITCHED_OFF = 'this_account_is_not_switched_on';

    /** A key is there, and whose it is has to be said as well. That is part of the choice of a protocol. */
    private const NO_LOGIN = 'this_odoo_signs_in_with_a_login';

    /** Asked for and not open yet, so that authorising the host would be the wrong thing to do. */
    private const WAITS_INSIDE = 'this_address_inside_the_network_is_not_open_yet';

    /** One step is two acts, and its reason says which of them is left. */
    private static function actionFor(string $key, string $reason): ?string
    {
        return match ($reason) {
            self::SWITCHED_OFF => 'api.v1.admin.odoo.update',
            self::NO_LOGIN => 'api.v1.admin.odoo.protocol',
            self::WAITS_INSIDE => 'api.v1.admin.odoo.private.show',
            default => self::ACTIONS[$key] ?? null,
        };
    }

    /**
     * Each step, answered from what is on record.
     *
     * Every one of these reads a column or a table that something else already maintains. Where a
     * step cannot be answered from the record, it answers **not done** — never *assume done*, which
     * is the direction that would tell an owner their account is ready when it is not.
     *
     * @return array<string, array{0: bool, 1: string}>
     */
    private static function facts(OdooConnection $connection, string $host): array
    {
        // The page's list and the server's own, which are the two that `HostGuard` asks before every
        // request. Counting only one of them stopped an account that worked, for an address its own
        // server allows. Which of them said yes is the reason, because only one of them has a name.
        $allowedBy = AuthorizedHosts::saidBy($host);
        $portIsOpen = $allowedBy !== null && AuthorizedHosts::allowsPort($host, HostApprovals::portOf((string) $connection->base_url));
        $approved = HostApprovals::isApproved($connection);
        // The other yes to the same question, for an address inside the company's own network.
        $inside = PrivateDestinations::isOpenFor($connection);
        $asked = $inside ? null : PrivateDestinations::latestOf($connection);
        $askedInside = $asked !== null && $asked->revoked_at === null && $asked->host === $host;

        $hasKey = $connection->api_key_encrypted !== null && $connection->api_key_encrypted !== '';
        $keyExpired = KeyLife::isOver($connection);

        // The two older protocols sign in with these besides the key, and so does an Odoo that has no other.
        $signsInWith = OdooProtocol::signsInWith($connection);
        $loginMissing = in_array('auth_login', $signsInWith, true) && blank($connection->auth_login);
        $named = filled($connection->database_name);
        $nameMissing = in_array('database_name', $signsInWith, true) && ! $named;

        $version = is_array($connection->version_info) ? $connection->version_info : [];
        $capabilities = is_array($connection->server_capabilities) ? $connection->server_capabilities : [];

        $companies = Company::query()
            ->where('odoo_connection_id', $connection->id)
            ->selectRaw('count(*) as all_of_them, count(*) filter (where is_selected) as kept')
            ->first();

        $discovered = (int) ($companies->all_of_them ?? 0);
        $kept = (int) ($companies->kept ?? 0);

        // The test reads the list of companies by itself, so that one alone is no synchronisation. And
        // what was read from the demo data is not from this account: going live takes its place in the
        // reading away and leaves the time.
        $read = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereNotNull('last_success_at')
            ->whereNotNull('cursor_write_date')
            ->pluck('step_key');
        $onlyTheCompanies = $read->isNotEmpty() && $read->every(static fn (?string $step): bool => $step === 'companies');

        return [
            self::HOST_AUTHORIZED => [
                $portIsOpen || $inside,
                match (true) {
                    $host === '' => 'the_base_url_names_no_host',
                    $inside => 'somebody_opened_this_address_inside_the_network',
                    ! $portIsOpen && $askedInside => self::WAITS_INSIDE,
                    $allowedBy !== null && ! $portIsOpen => 'the_port_is_not_allowed_on_this_host',
                    $allowedBy === OdooAuthorizedHost::BY_A_PERSON => 'somebody_authorised_this_host_here',
                    $allowedBy === OdooAuthorizedHost::BY_THE_SERVER => 'the_server_itself_allows_this_host',
                    default => 'the_host_is_not_on_this_installations_list',
                },
            ],

            self::HOST_APPROVED => [
                $approved,
                'nobody_has_approved_this_host_for_this_account',
            ],

            self::CREDENTIAL => [
                $hasKey && ! $keyExpired && ! $loginMissing,
                match (true) {
                    $keyExpired => 'the_installed_key_has_expired',
                    $hasKey && $loginMissing => self::NO_LOGIN,
                    default => 'no_api_key_is_installed',
                },
            ],

            // Optional over JSON-2, and `done` either way there — with the reason saying which, because
            // "we have one" and "this installation needs none" are different facts about the same account.
            self::DATABASE_NAME => [
                ! $nameMissing,
                match (true) {
                    $named => 'a_database_name_is_set',
                    $nameMissing => 'this_odoo_signs_in_with_a_database_name',
                    default => 'this_installation_needs_no_database_name',
                },
            ],

            // `version_info` is the transcript of a test that Odoo answered, and is dropped when the
            // address or the database changes. `verified_at` is no part of this: it says that the
            // user may change nothing, and waiting for it here held a tested account at this step.
            self::CONNECTION_TESTED => [
                $version !== [] && ($connection->capabilities_checked_at !== null || $connection->verified_at !== null),
                'no_successful_live_call_has_been_made',
            ],

            /*
             * Read from the stored ladder, and **not done** when there is none. A connection nobody
             * has probed has not been shown able to do anything, and the direction this file is
             * explicit about — never assume done — is what keeps an unprobed account from being
             * handed thirty datasets.
             *
             * Only the required rungs. Synchronisation is optional on the ladder for the obvious
             * reason: it is what this step is a prerequisite *for*.
             */
            self::CAPABILITIES_VERIFIED => [
                CapabilityLadder::storedIsVerified($connection),
                CapabilityLadder::storedFailedAt($connection) ?? 'the_connection_has_not_been_probed',
            ],

            // Either record will do: what the user may do with each model, or a field map of one.
            self::CAPABILITIES => [
                $capabilities !== [] || OdooCapability::query()
                    ->where('odoo_connection_id', $connection->id)
                    ->whereNotNull('probed_at')
                    ->exists(),
                'what_this_server_exposes_has_not_been_detected',
            ],

            // Odoo's own answer about this user, kept by `ReadOnlyRights`. This platform changes nothing
            // whatever the user may do; a key that could is a danger in anybody else's hands.
            self::READ_ONLY_VERIFIED => [
                $connection->verified_at !== null && ($capabilities['read_only_confirmed'] ?? false) === true,
                match ($capabilities['outcome'] ?? null) {
                    ReadOnlyRights::MAY_CHANGE => 'the_odoo_user_may_change_records',
                    ReadOnlyRights::MAY_NOT_READ => 'the_odoo_user_may_not_read_what_is_needed',
                    ReadOnlyRights::UNANSWERED => 'odoo_did_not_say_what_this_user_may_do',
                    default => 'read_only_access_has_not_been_confirmed_against_this_server',
                },
            ],

            self::COMPANIES_DISCOVERED => [
                $discovered > 0,
                'no_company_has_been_read_from_this_account',
            ],

            self::COMPANIES_SELECTED => [
                $kept > 0,
                'no_company_from_this_account_has_been_selected',
            ],

            // `provider` and not `is_active`: an account on the demo dataset is configured and
            // reading nothing real, and telling an owner it is active would be the plainest kind of
            // wrong answer.
            self::ACTIVATED => [
                $connection->provider === 'json2' && (bool) $connection->is_active,
                $connection->provider === 'mock' ? 'this_account_is_still_reading_the_demo_dataset' : self::SWITCHED_OFF,
            ],

            // What has come across has come across, also while the account is refused today.
            self::SYNCHRONISED => [
                $discovered > 0 && $kept > 0 && ! $onlyTheCompanies
                    && ($read->isNotEmpty() || ($connection->last_health_check_at !== null && $connection->health_state === 'healthy')),
                'nothing_has_come_across_from_this_account_yet',
            ],
        ];
    }
}
