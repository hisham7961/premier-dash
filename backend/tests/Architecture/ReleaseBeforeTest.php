<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use App\Http\Middleware\CapabilityIsOn;
use App\Http\Middleware\ProofIsOpenToWhoeverNamesIt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the release before offered is offered still, and at the same right.
 *
 * `tests/Fixtures/release_before.json` was written from that release by `tools/release/fixture.sh`:
 * every address with what stands before it, the permissions and what each role is given, the figures,
 * reports, checks, notices, approvals, tools of the assistant, commands and keys. The same script that
 * read it there is run here, and the two are held against each other. Neither side is a list somebody
 * typed, so what is lost is lost by a name that was in use.
 *
 * What the web and the phone app offer is held by `releaseBefore.test.mjs` and
 * `release_before_test.dart`, and what the answers hold by `tools/release/walk.sh`, which needs a
 * filled database and some minutes.
 */
final class ReleaseBeforeTest extends TestCase
{
    /**
     * What is different on purpose: why, with what takes its place, and what it is. A name that is no
     * difference any more fails as well.
     *
     * @var array<string, list<string>>
     */
    private const ON_PURPOSE = [
        // docs/v5/OWNER_DIRECTIVE.md, section 7, decision 2. RESEARCH_TIMEOUT_SECONDS says it now, and a source is followed inside its own host.
        'The owner had one reader made for all public pages, so the reading of law has no waiting time and no count of hops of its own.' => [
            'environment, read: LEGAL_FETCH_MAX_REDIRECTS no longer',
            'environment, read: LEGAL_FETCH_TIMEOUT_SECONDS no longer',
        ],
        // docs/v5/OWNER_DIRECTIVE.md, section 10. SensitiveJournalsTest holds what each of them opens.
        'The owner set journal lines behind permissions of their own, which nobody has until they are given.' => [
            'addresses, GET v1/ledger/entry-lines, asks: permission:finance.view no longer',
            'addresses, GET v1/ledger/entry-lines, asks: permission:finance.view_journal_details as well',
            'drilldowns, ledger-lines: "finance.view_journal_details" in place of "finance.view"',
        ],
        // PageAccessTest holds it. The apps of that release do not read it.
        'Every signed-in answer says which rights it was given under, so that an open screen hears of a change.' => [
            'before_every_address: App\Http\Middleware\StampAuthority as well',
        ],
        // docs/UPGRADE.md, "Who may do what with tax". TaxPermissionMappingTest holds the migration.
        'The owner divided tax into permissions of its own, and whoever could do the same before was given them.' => [
            'addresses, GET v1/tax/consistency, asks: permission:tax.view_exposure as well',
            'addresses, GET v1/tax/consistency, asks: permission:tax.view_registrations as well',
            'addresses, GET v1/tax/settings, asks: permission:tax.view_registrations as well',
            'addresses, PUT v1/tax/settings/{company}, asks: permission:admin.manage_settings no longer',
            'addresses, PUT v1/tax/settings/{company}, asks: permission:tax.manage_settings|tax.manage_registrations as well',
            'addresses, PUT v1/tax/taxes/{tax}/category, asks: permission:admin.manage_settings no longer',
            'addresses, PUT v1/tax/taxes/{tax}/category, asks: permission:tax.manage_settings as well',
            'approvals, legal.filing.submit_external: "tax.approve_returns" in place of "legal.approve_actions"',
            'reports, tax_settings_review, also: "tax.view_registrations" in place of null',
        ],
        // docs/UPGRADE.md, "Planned cash and what to buy". The phone app of that release asks for the
        // password wherever the server does.
        'An approval is signed by whoever gives it: the password is asked for again, unless it was just typed.' => [
            'addresses, PATCH v1/analytics/cash-flow/assumptions/{assumption}, asks: reauth as well',
            'addresses, POST v1/analytics/reorder/decisions, asks: reauth as well',
            'addresses, POST v1/legal/approvals/{approval}/approval, asks: reauth as well',
            'addresses, POST v1/legal/entities/{entity}/governance-acts/{act}/record, asks: reauth as well',
            'addresses, POST v1/legal/entities/{entity}/governance-acts/{act}/withdraw, asks: reauth as well',
        ],
        // Nothing in the release before asked for this approval, so none was ever given.
        'Consolidation is agreed to part by part: finance.consolidation_structure.approve, _policy, _chart and _adjustment.' => [
            'approvals, legal.consolidation.enable: gone',
        ],
        'The framework handed out stored files there to whoever held a signed address, which nothing here ever made. A file leaves through an address that asks who is reading.' => [
            'addresses, GET storage/{path}: gone',
            'addresses, PUT storage/{path}: gone',
        ],
        'These stand before every address and turn away an adviser from outside and a record of another company; nobody else.' => [
            'before_every_address: App\Http\Middleware\AuthorityStandsUnderTheAddress as well',
            'before_every_address: App\Http\Middleware\KeepAdvisersToTheirEngagement as well',
            'before_every_address: App\Http\Middleware\RecordsStandUnderTheirAddress as well',
        ],
        'These turn nobody away: one says how old the figures are, one keeps a page from asking twice, and one says which two texts differ where an approval was given for another.' => [
            'before_every_address: App\Http\Middleware\AskOnceWhileReading as well',
            'before_every_address: App\Http\Middleware\SayBothDigests as well',
            'before_every_address: App\Http\Middleware\StampPlatformState as well',
        ],
    ];

    /**
     * What came to stand before many addresses at once, and why that takes nothing from anybody.
     *
     * @var array<string, string>
     */
    private const CAME_SINCE = [
        CapabilityIsOn::class => 'A part of the centre the owner has turned off. None is as shipped, and what is on record is read all the same.',
        ProofIsOpenToWhoeverNamesIt::class => 'A paper or a letter named as proof has to be one its sender may open. Whoever could name it honestly can still, and no address is closed by it.',
        'guardrail:export.produce' => 'A rule the owner wrote may stop a file. As shipped none does, and the rules that come with it advise.',
        'guardrail:approval.grant' => 'The same, of an approval.',
        'scanned' => 'A file is looked at before it is kept, once a scanner is set up.',
    ];

    /**
     * What whoever held it could hand on to somebody else in that release and only an owner gives now, so
     * that nobody chooses the second of two people. Whoever has one keeps it.
     */
    private const ONLY_AN_OWNER_GIVES = ['legal.approve_actions', 'legal.approve_rules'];

    #[Test]
    public function what_it_offered_is_offered_still(): void
    {
        $found = self::differences(self::before(), self::now());
        $named = array_merge(...array_values(self::ON_PURPOSE));

        self::assertSame([], array_values(array_diff($found, $named)), 'This is not as it was in the release before. Put it back, or name it in ON_PURPOSE with the reason and with what takes its place.');
        self::assertSame([], array_values(array_diff($named, $found)), 'This is named as different and is not.');
    }

    /** What a role could open. Whose rights are their own is asked by TaxPermissionMappingTest. */
    #[Test]
    public function every_role_opens_what_it_opened(): void
    {
        [$before, $now] = [self::before(), self::now()];
        $shut = [];

        foreach ($before['roles'] as $role => $held) {
            foreach (array_intersect_key($before['addresses'], $now['addresses']) as $address => ['asks' => $asked]) {
                if (self::opens($held, $asked) && ! self::opens($now['roles'][$role] ?? [], $now['addresses'][$address]['asks'])) {
                    $shut[] = "{$role}: {$address}";
                }
            }
        }

        // The owner took journal lines out of every role, and gives them to a person or for a company.
        $shut = array_values(array_diff($shut, ['accountant: GET v1/ledger/entry-lines', 'manager: GET v1/ledger/entry-lines']));

        self::assertSame([], $shut, 'A role could open this in the release before and no longer can.');
    }

    #[Test]
    public function whoever_may_give_permissions_hands_on_what_they_could_but_for_the_ones_named_here(): void
    {
        self::assertSame(self::ONLY_AN_OWNER_GIVES, array_values(array_intersect(Permissions::givenByAnOwnerOnly(), array_keys(self::before()['permissions']))));
    }

    /** @param  list<string>|string  $held */
    private static function opens(array|string $held, array $asked): bool
    {
        foreach (preg_filter('/^permission:/', '', $asked) as $any) {
            if ($held !== '*' && array_intersect(explode('|', $any), $held) === []) {
                return false;
            }
        }

        return true;
    }

    /**
     * What stood there and does not, and what does not say what it said. What came since is no
     * difference, but for what somebody is asked for.
     *
     * @return list<string>
     */
    private static function differences(mixed $before, mixed $now, string $at = '', string $last = ''): array
    {
        if (! is_array($before)) {
            return $before === $now ? [] : [$at.': '.json_encode($now).' in place of '.json_encode($before)];
        }

        $found = [];

        if (! array_is_list($before)) {
            foreach ($before as $key => $one) {
                $here = $at === '' ? (string) $key : "{$at}, {$key}";
                $found = [...$found, ...(array_key_exists($key, (array) $now) ? self::differences($one, $now[$key], $here, (string) $key) : ["{$here}: gone"])];
            }

            return $found;
        }

        foreach (array_diff($before, (array) $now) as $gone) {
            $found[] = "{$at}: {$gone} no longer";
        }

        foreach (in_array($last, ['asks', 'before_every_address'], true) ? array_diff((array) $now, $before) : [] as $more) {
            // `guardrail:export.produce,reorder` is one of the kind `guardrail:export.produce`.
            if (! isset(self::CAME_SINCE[strtok($more, ',')])) {
                $found[] = "{$at}: {$more} as well";
            }
        }

        return $found;
    }

    /** @return array<string, mixed> */
    private static function before(): array
    {
        return json_decode((string) file_get_contents(base_path('tests/Fixtures/release_before.json')), true, flags: JSON_THROW_ON_ERROR)['server'];
    }

    /** @return array<string, mixed> */
    private static function now(): array
    {
        static $now;

        return $now ??= json_decode((string) shell_exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, base_path('../tools/release/offers.php'), base_path()]))), true, flags: JSON_THROW_ON_ERROR);
    }
}
