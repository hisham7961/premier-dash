<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tests\Feature\Legal\GovernanceSpineTest;

/**
 * The governance catalogue, held from the outside.
 *
 * Four things have to agree about it and nothing in PHP makes them: the catalogue itself, the
 * database CHECK that closes `legal_governance_acts.kind`, the fact catalogue each kind may cause a
 * fact of, and the vocabularies for who decided and how. A kind added to one and not another is
 * silent in both directions — a kind the database refuses looks like a bug in the service, and a
 * kind the catalogue does not declare is stored and then masked as sensitive for ever because
 * `isSensitive()` defaults that way.
 *
 * This reads the migration's source rather than the live schema, for the reason
 * `DataQualityCoverageTest` and `DerivedFigureCoverageTest` do: the lists are the deliverable, and
 * a test that queried `information_schema` would pass on a database somebody had altered by hand.
 * {@see GovernanceSpineTest} is the one that asks PostgreSQL.
 */
final class GovernanceActCoverageTest extends TestCase
{
    private function migration(): string
    {
        $path = dirname(__DIR__, 2)
            .'/database/migrations/2027_01_02_090000_a_governance_act_and_the_separate_proof_an_authority_registered_it.php';

        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }

    #[Test]
    public function the_database_refuses_exactly_the_kinds_the_catalogue_does_not_declare(): void
    {
        $source = $this->migration();

        self::assertMatchesRegularExpression(
            "/'kind_known' => \"kind in \(([^\"]+)\)\"/",
            $source,
            'the kind CHECK has been rewritten in a shape this test cannot read',
        );

        preg_match("/'kind_known' => \"kind in \(([^\"]+)\)\"/", $source, $found);

        $inTheDatabase = array_map(
            static fn (string $quoted): string => trim($quoted, " '"),
            explode(',', $found[1]),
        );

        sort($inTheDatabase);
        $declared = GovernanceActKind::all();
        sort($declared);

        self::assertSame($declared, $inTheDatabase, 'the catalogue and the CHECK have drifted apart');
    }

    #[Test]
    public function the_two_vocabularies_in_the_database_are_the_two_in_the_catalogue(): void
    {
        $source = $this->migration();

        foreach ([
            'body_known' => GovernanceActKind::BODIES,
            'decision_mode_known' => GovernanceActKind::DECISION_MODES,
        ] as $check => $declared) {
            foreach ($declared as $value) {
                self::assertStringContainsString("'".$value."'", $source, $check.' is missing '.$value);
            }
        }
    }

    #[Test]
    public function no_kind_may_cause_a_fact_the_fact_catalogue_does_not_declare(): void
    {
        // A fact naming a cause outside its kind's list is a fact attributed to a decision that
        // cannot have produced it. A kind naming a fact key that does not exist is worse: nothing
        // would ever match it and the attribution would silently never be made.
        foreach (GovernanceActKind::all() as $kind) {
            foreach (GovernanceActKind::mayCause($kind) as $factKey) {
                self::assertTrue(
                    LegalFactKey::exists($factKey),
                    $kind.' may cause '.$factKey.', which the fact catalogue does not declare',
                );
            }
        }
    }

    #[Test]
    public function a_kind_that_may_cause_a_protected_fact_is_itself_protected(): void
    {
        // Sensitivity is declared rather than computed — see `GovernanceActKind`'s docblock for why,
        // and `dividend_declaration` for the case computing gets wrong. This holds the one direction
        // that must never be wrong: an act that causes a masked fact cannot itself be open, because
        // then the act is a side door to the fact.
        foreach (GovernanceActKind::all() as $kind) {
            foreach (GovernanceActKind::mayCause($kind) as $factKey) {
                if (! LegalFactKey::isSensitive($factKey)) {
                    continue;
                }

                self::assertTrue(
                    GovernanceActKind::isSensitive($kind),
                    $kind.' may cause the protected fact '.$factKey.' and would be readable without the grant that masks it',
                );
            }
        }
    }

    #[Test]
    public function the_kinds_that_cause_no_fact_and_are_still_protected_say_why(): void
    {
        // The cases computing would have got wrong, pinned as a list so that a future contributor
        // removing one has to say why rather than tidy it. Each is sensitive because its
        // *particulars* can name a person, not because of any fact it causes.
        $protectedWithoutCausingAFact = array_values(array_filter(
            GovernanceActKind::sensitiveKinds(),
            static fn (string $kind): bool => GovernanceActKind::mayCause($kind) === [],
        ));

        self::assertSame([
            GovernanceActKind::COUNTRY_STUDY,
            GovernanceActKind::INCORPORATION,
            GovernanceActKind::CONSTITUTIONAL_AMENDMENT,
            GovernanceActKind::SIGNATORY_AUTHORITY,
            GovernanceActKind::DELEGATION_OF_AUTHORITY,
            GovernanceActKind::AUTHORITY_REVOCATION,
            GovernanceActKind::SHAREHOLDER_MEETING,
            GovernanceActKind::DIVIDEND_DECLARATION,
            GovernanceActKind::REGISTER_ATTESTATION,
            GovernanceActKind::RESOLUTION_OTHER,
        ], $protectedWithoutCausingAFact);
    }

    #[Test]
    public function every_kind_declares_a_requirement_the_database_accepts(): void
    {
        foreach (GovernanceActKind::all() as $kind) {
            self::assertContains(
                GovernanceActKind::defaultRequirement($kind),
                GovernanceActKind::REQUIREMENTS,
                $kind,
            );
        }

        foreach (GovernanceActKind::REQUIREMENTS as $requirement) {
            self::assertStringContainsString("'".$requirement."'", $this->migration());
        }
    }

    #[Test]
    public function a_kind_nobody_classified_is_treated_as_protected(): void
    {
        // `LegalFactKey::isSensitive()`'s judgement, taken whole: the safe reading of "I do not know
        // whether this discloses the beneficial owners" is that it might.
        self::assertTrue(GovernanceActKind::isSensitive('a_kind_added_without_reading_this_file'));
        self::assertSame([], GovernanceActKind::mayCause('a_kind_added_without_reading_this_file'));
        self::assertSame(
            GovernanceActKind::REGISTRATION_UNKNOWN,
            GovernanceActKind::defaultRequirement('a_kind_added_without_reading_this_file'),
        );
    }

    #[Test]
    public function every_kind_requires_at_least_one_particular(): void
    {
        // A kind whose particulars may be empty is a row that says only its own name, and the
        // content digest an approval is bound to would then be a digest of the kind alone — the
        // same approval would cover every act of that kind.
        $catalogue = GovernanceActKind::catalogue();

        foreach ($catalogue as $kind => [, $required]) {
            self::assertNotSame([], $required, $kind.' would record nothing but its own name');
        }
    }

    #[Test]
    public function the_digest_is_stable_under_key_order_and_moves_with_the_content(): void
    {
        // The property §4's binding rests on, and the reason the particulars are sorted: a reviewer
        // is never asked to re-approve a re-encoding, and is always asked to re-approve a change.
        $act = [
            'kind' => 'share_transfer',
            'title' => 'Transfer of 400 shares',
            'particulars' => ['shares_transferred' => '400', 'consideration' => '1000000'],
        ];

        $one = GovernanceActKind::digestOf($act);
        $reordered = GovernanceActKind::digestOf([
            ...$act,
            'particulars' => ['consideration' => '1000000', 'shares_transferred' => '400'],
        ]);
        $changed = GovernanceActKind::digestOf([
            ...$act,
            'particulars' => ['shares_transferred' => '500', 'consideration' => '1000000'],
        ]);

        self::assertSame($one, $reordered);
        self::assertNotSame($one, $changed);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $one);
    }

    #[Test]
    public function particulars_are_typed_per_kind_and_not_a_free_bag(): void
    {
        self::assertSame(['unknown_act_kind'], GovernanceActKind::problemsWith('not_a_kind', []));

        self::assertSame(
            ['missing:from_status', 'missing:to_status'],
            GovernanceActKind::problemsWith(GovernanceActKind::LIFECYCLE_TRANSITION, []),
        );

        // An empty list is present and says nothing, which is the hole the fact catalogue's own
        // check leaves and this one does not.
        self::assertSame(
            ['missing:from_status'],
            GovernanceActKind::problemsWith(GovernanceActKind::LIFECYCLE_TRANSITION, [
                'from_status' => [],
                'to_status' => 'active',
            ]),
        );

        self::assertSame(
            ['unexpected:per_holder'],
            GovernanceActKind::problemsWith(GovernanceActKind::DIVIDEND_DECLARATION, [
                'currency' => 'AED',
                'total_amount' => '250000',
                // Refused on purpose: who got what follows from the ownership register at the record
                // date, which is already masked and already dated. A second copy here would be a
                // second place to mask and a second place to forget.
                'per_holder' => ['Someone' => '125000'],
            ]),
        );

        self::assertSame([], GovernanceActKind::problemsWith(GovernanceActKind::DIVIDEND_DECLARATION, [
            'currency' => 'AED',
            'total_amount' => '250000',
            'record_date' => '2026-12-01',
        ]));
    }

    #[Test]
    public function the_catalogue_is_read_the_way_the_fact_catalogue_is(): void
    {
        // Both are `catalogue()` returning an array keyed by the vocabulary, with `exists()`,
        // `isSensitive()`, `sensitiveKinds()`/`sensitiveKeys()` and `problemsWith()` beside it. The
        // point of the symmetry is that a reader who has understood one has understood both, so it
        // is worth a test rather than a comment.
        $governance = new ReflectionClass(GovernanceActKind::class);
        $facts = new ReflectionClass(LegalFactKey::class);

        foreach (['catalogue', 'all', 'exists', 'isSensitive', 'problemsWith'] as $method) {
            self::assertTrue($governance->hasMethod($method), 'GovernanceActKind::'.$method);
            self::assertTrue($facts->hasMethod($method), 'LegalFactKey::'.$method);
        }
    }
}
