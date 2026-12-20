<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Where anything steps outside the legal-entity scope, and what stands in its place.
 *
 * The twin of {@see HttpCompanyScopeTest}, and deliberately wider. The company scope is dropped
 * only in controllers, so that test walks `app/Http`. The legal scope is dropped only in the
 * **domain layer** — the directory that writes legal records and the context that derives the scope
 * itself — and nowhere in `app/Http` at all. Walking `app/Http` alone would therefore find nothing
 * and pass forever, which is the worst kind of guard: one that reports a clean tree because it is
 * looking at the wrong half of it. This walks all of `app/`, and the HTTP layer's emptiness is a
 * claim this test makes rather than an assumption it rests on.
 *
 * `LegalEntityScoped`'s docblock used to say the opt-out list started at zero. It never did: five of
 * the six sites below shipped with M1a, in the same commit as the trait. That sentence is the reason
 * this test exists at all — a reader who believed it would have stopped looking for the grant check
 * in exactly the five methods that have one.
 *
 * ## Four kinds, each held to something a machine can check
 *
 * An allowlist whose only requirement is "be on the list" excuses the tree instead of describing it.
 * So each entry declares *why* it is safe, and the reason has to be of a kind this test can verify:
 *
 * - **`rechecks`** — the method asks `allows()` or `isGranted()` about the record before touching it.
 *   The grant check *is* the boundary once the scope is gone, so it must be in the same method.
 * - **`creates`** — the opt-out is on an insert. The row does not exist yet, so no scope could have
 *   contained it, and there is nothing to re-check.
 * - **`probes`** — an existence check whose answer names nobody. Verified by what the query may *not*
 *   do: no `first()`, `get()`, `pluck()` or `value()`, so there is no row to leak a field from.
 * - **`derives`** — it computes the scope. Nothing can be checked against the scope here without a
 *   cycle, so instead the kind is pinned to the one file allowed to use it.
 *
 * Adding a site means adding a line here, with its kinds and its reason, which is the point.
 */
final class LegalEntityScopeOptOutTest extends TestCase
{
    /**
     * Every place under `app/` that drops the legal-entity scope.
     *
     * Keyed by `relative/path.php::method`. `kinds` is one or more of `rechecks`, `creates`,
     * `probes`, `derives`; `why` is read by whoever adds the next one.
     *
     * @var array<string, array{kinds: list<string>, why: string}>
     */
    private const ALLOWED = [
        'Domain/Legal/LegalEntityDirectory.php::problemsWith' => [
            'kinds' => ['probes'],
            'why' => 'The duplicate-registration check behind `legal_entities_registration_unique`. '
                .'The partial unique index it reports is itself unscoped, so a scoped check would '
                .'report no conflict and let the insert fail as a 500 with a constraint name in it — '
                .'and it would do that precisely when the holder is an entity this reader cannot see, '
                .'which is the case the check exists for. It asks `exists()` and nothing else: the '
                .'problem key names no entity, because that a government-issued number is claimed is '
                .'what an owner needs to resolve a duplicate, and who holds it is a company fact §29 '
                .'keeps out of a validation message.',
        ],
        'Domain/Legal/LegalEntityDirectory.php::create' => [
            'kinds' => ['creates'],
            'why' => 'The entity does not exist yet. Every scope is a predicate on rows, and there is '
                .'no row. The authority to create one is the route\'s `legal.manage_entities`.',
        ],
        'Domain/Legal/LegalEntityDirectory.php::propose' => [
            'kinds' => ['rechecks', 'creates'],
            'why' => 'Two sites. The live-link lookup must see a link to an entity this reader cannot '
                .'reach, or §5\'s "do not duplicate a real company" would hold only for the entities '
                .'they happen to hold; it is bounded by the `company_id` the caller was granted on the '
                .'line above, and the two answers it can give — `already_linked` and '
                .'`company_belongs_to_another_legal_entity` — are both about that company. The insert '
                .'then creates the very link the grant would be derived from.',
        ],
        'Domain/Legal/LegalEntityDirectory.php::recordFact' => [
            'kinds' => ['rechecks', 'creates'],
            'why' => '`allows($entityId)` is the first statement in the method and returns '
                .'`unknown:legal_entity` when it fails. The insert that follows is inside the '
                .'transaction and carries that id.',
        ],
        'Domain/Access/LegalEntityContext.php::grantedIds' => [
            'kinds' => ['derives'],
            'why' => 'It reads `user_legal_entity_access` to compute the scope. Applying the scope '
                .'here would make the scope depend on itself.',
        ],
    ];

    /** The kinds an entry may declare. */
    private const KINDS = ['rechecks', 'creates', 'probes', 'derives'];

    #[Test]
    public function every_place_that_drops_the_legal_entity_scope_is_named_here(): void
    {
        $found = $this->optOutSites();

        $undeclared = array_values(array_diff(array_keys($found), array_keys(self::ALLOWED)));
        $stale = array_values(array_diff(array_keys(self::ALLOWED), array_keys($found)));

        self::assertSame(
            [],
            $undeclared,
            "Something drops the legal-entity scope and is not named in this test's allowlist.\n"
            ."Add it with its kinds and the reason it is safe, or stop dropping the scope:\n"
            .implode("\n", $undeclared),
        );

        // Both directions. A stale entry is how an allowlist stops describing the tree and starts
        // excusing it — and a reason left behind for a method that no longer does the thing reads,
        // to the next person, as a reason the method still needs.
        self::assertSame(
            [],
            $stale,
            "This test's allowlist names a site that no longer drops the scope. Remove it:\n"
            .implode("\n", $stale),
        );
    }

    #[Test]
    public function the_http_layer_never_drops_the_legal_entity_scope(): void
    {
        $inHttp = array_values(array_filter(
            array_keys($this->optOutSites()),
            static fn (string $site): bool => str_starts_with($site, 'Http/'),
        ));

        // The strong claim, and the reason this test walks `app/` rather than `app/Http`. A legal
        // record is reached by a controller through the scope or not at all: the places that opt out
        // are the ones that *write* a legal record or *compute* the scope, and both are service
        // classes a controller calls. A controller that needed the hatch would be a controller doing
        // the directory's job, and the grant check would be in the wrong layer to be reused.
        self::assertSame(
            [],
            $inHttp,
            "A controller drops the legal-entity scope. Move the work into the domain layer, where\n"
            ."the grant check lives and can be reused, and leave the controller reading through the\n"
            ."scope:\n".implode("\n", $inHttp),
        );
    }

    #[Test]
    public function every_entry_declares_a_kind_this_test_can_check_and_a_reason(): void
    {
        foreach (self::ALLOWED as $site => $entry) {
            self::assertNotSame([], $entry['kinds'], $site.' declares no kind');

            foreach ($entry['kinds'] as $kind) {
                self::assertContains($kind, self::KINDS, $site.' declares an unknown kind: '.$kind);
            }

            // Long enough to be a reason rather than a label. "Needed" is not a reason.
            self::assertGreaterThan(
                40,
                mb_strlen(trim($entry['why'])),
                $site.' declares a reason too short to be one',
            );
        }
    }

    #[Test]
    public function a_site_that_reaches_a_record_re_checks_the_grant_in_the_same_method(): void
    {
        $found = $this->optOutSites();
        $missing = [];

        foreach ($this->sitesOfKind('rechecks') as $site) {
            $body = $found[$site] ?? '';

            if (! str_contains($body, 'allows(') && ! str_contains($body, 'isGranted(')) {
                $missing[] = $site;
            }
        }

        self::assertSame(
            [],
            $missing,
            "A method reaches a legal record outside the scope and never asks whether the caller was\n"
            ."granted it. That check is the boundary once the scope is gone:\n".implode("\n", $missing),
        );
    }

    #[Test]
    public function a_probe_cannot_return_a_row_and_so_cannot_leak_a_field(): void
    {
        $found = $this->optOutSites();
        $offenders = [];

        foreach ($this->sitesOfKind('probes') as $site) {
            $body = $this->normalise($found[$site] ?? '');

            if (! str_contains($body, '->exists()')) {
                $offenders[] = $site.' declares `probes` and never calls exists()';
            }

            // The whole of the claim. An existence check discloses one bit about rows the caller
            // cannot see, which §29 permits here for a public registration number. A fetched row
            // discloses a name, a country and a formation date, which it does not.
            foreach (['->first()', '->get()', '->pluck(', '->value(', '->firstOrFail()'] as $fetch) {
                if (str_contains($body, $fetch)) {
                    $offenders[] = $site.' declares `probes` and calls '.$fetch;
                }
            }
        }

        self::assertSame([], $offenders, implode("\n", $offenders));
    }

    #[Test]
    public function a_creation_really_is_a_creation(): void
    {
        $found = $this->optOutSites();
        $offenders = [];

        foreach ($this->sitesOfKind('creates') as $site) {
            $body = $this->normalise($found[$site] ?? '');

            // The exemption is "there is no row yet", so the opt-out has to be on the insert itself.
            // A `withoutLegalEntityScope()` that reads, in a method that also happens to create
            // something, is a different exemption needing a different reason.
            if (! str_contains($body, 'withoutLegalEntityScope()->create(')) {
                $offenders[] = $site.' declares `creates` and no opt-out leads to a create()';
            }
        }

        self::assertSame([], $offenders, implode("\n", $offenders));
    }

    #[Test]
    public function only_the_scopes_own_derivation_may_claim_to_derive_the_scope(): void
    {
        foreach ($this->sitesOfKind('derives') as $site) {
            // Otherwise `derives` is a free pass: it is the one kind with nothing to verify against,
            // because verifying it against the scope is the cycle it exists to break.
            self::assertStringStartsWith(
                'Domain/Access/LegalEntityContext.php::',
                $site,
                $site.' claims to derive the legal-entity scope. Only `LegalEntityContext` does.',
            );
        }
    }

    #[Test]
    public function the_traits_docblock_does_not_claim_the_list_is_empty(): void
    {
        $trait = (string) file_get_contents(app_path('Models/Concerns/LegalEntityScoped.php'));

        // It said "Starting that list at zero is the point" while five of these six sites were in the
        // same commit. A reader who believed it would have stopped looking for the grant check in the
        // five methods that have one.
        self::assertStringNotContainsString(
            'Starting that list at zero',
            $trait,
            'app/Models/Concerns/LegalEntityScoped.php claims the opt-out list starts at zero. '
            .'There are '.count(self::ALLOWED).' sites, every one of them listed in this test.',
        );

        self::assertStringContainsString(
            'LegalEntityScopeOptOutTest',
            $trait,
            'The trait must point at the test that holds the set, so a reader of '
            .'`withoutLegalEntityScope()` can find out what else uses it.',
        );
    }

    /**
     * Sites declaring a given kind.
     *
     * @return list<string>
     */
    private function sitesOfKind(string $kind): array
    {
        $sites = [];

        foreach (self::ALLOWED as $site => $entry) {
            if (in_array($kind, $entry['kinds'], true)) {
                $sites[] = $site;
            }
        }

        self::assertNotSame([], $sites, 'no site declares `'.$kind.'` — this case is vacuous');

        return $sites;
    }

    /** Collapse a method body to one line, so a call chain split across lines still matches. */
    private function normalise(string $body): string
    {
        return (string) preg_replace('/\s+/', '', $body);
    }

    /**
     * Every opt-out site under `app/`, as `relative/path.php::method` => the method's source.
     *
     * @return array<string, string>
     */
    private function optOutSites(): array
    {
        $sites = [];
        $base = app_path();

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (! str_contains($source, 'withoutLegalEntityScope')) {
                continue;
            }

            $relative = str_replace($base.'/', '', $file->getPathname());

            // The trait declares the method; it does not use it.
            if ($relative === 'Models/Concerns/LegalEntityScoped.php') {
                continue;
            }

            foreach ($this->methods($source) as $method => $body) {
                if (str_contains($body, 'withoutLegalEntityScope')) {
                    $sites[$relative.'::'.$method] = $body;
                }
            }
        }

        self::assertNotEmpty($sites, 'no opt-out site was found at all — this guard is vacuous');

        return $sites;
    }

    /**
     * Each method of a class, by brace balance.
     *
     * The same crude walk `HttpCompanyScopeTest` uses, and crude for the same reason: the only
     * question is which lines belong to which method, and a PHP parser is a dependency.
     *
     * @return array<string, string>
     */
    private function methods(string $source): array
    {
        $methods = [];
        $current = null;
        $depth = 0;
        $body = '';

        foreach (explode("\n", $source) as $line) {
            if ($current === null) {
                if (preg_match('/function\s+(\w+)\s*\(/', $line, $match) === 1) {
                    $current = $match[1];
                    $body = $line."\n";
                    $depth = substr_count($line, '{') - substr_count($line, '}');

                    if ($depth <= 0 && str_contains($line, '{')) {
                        $methods[$current] = $body;
                        $current = null;
                    }
                }

                continue;
            }

            $body .= $line."\n";
            $depth += substr_count($line, '{') - substr_count($line, '}');

            if ($depth <= 0 && str_contains($body, '{')) {
                $methods[$current] = $body;
                $current = null;
                $body = '';
            }
        }

        return $methods;
    }
}
