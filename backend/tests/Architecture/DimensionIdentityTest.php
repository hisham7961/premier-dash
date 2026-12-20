<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Intelligence\DimensionDefinition;
use App\Domain\Intelligence\DimensionRegistry;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every dimension the engine can group by has been judged: does its label name somebody?
 *
 * This is the guard that was missing. `counterparty` was added to `DimensionRegistry` and to
 * two report definitions and to nobody's privacy list, and `EngineReading::IDENTIFYING` — a
 * hand-kept allowlist with nothing checking it — simply did not mention it. The result, under
 * the privacy mode the product calls its default, was every customer and supplier the business
 * charges VAT to leaving by name with the tax beside it, while the stored turn recorded
 * `minimised: true`.
 *
 * So the question is asked of the class rather than of the instance. A dimension must appear in
 * `NAMED_RECORDS` or in `NOT_AN_IDENTITY`, or be derived as a party from its own label. Adding
 * one without classifying it fails here — and, until someone does classify it, it is treated at
 * runtime as an identity and withheld, which is the direction this has to fail in.
 */
final class DimensionIdentityTest extends TestCase
{
    #[Test]
    public function every_dimension_is_classified_one_way_or_the_other(): void
    {
        $unjudged = [];

        foreach (DimensionRegistry::all() as $id => $definition) {
            if (
                in_array($id, EngineReading::NAMED_RECORDS, true)
                || in_array($id, EngineReading::NOT_AN_IDENTITY, true)
                || EngineReading::labelsAParty($definition)
            ) {
                continue;
            }

            $unjudged[] = $id;
        }

        self::assertSame(
            [],
            $unjudged,
            'These dimensions are in neither EngineReading::NAMED_RECORDS nor ::NOT_AN_IDENTITY: '
            .implode(', ', $unjudged).'. Decide whether each names a real-world party, person or '
            .'record — if it does, its label is withheld from a provider under protected mode and it '
            .'is cited as a record; if it does not, say so in NOT_AN_IDENTITY with the reason.',
        );
    }

    #[Test]
    public function no_dimension_is_declared_both_ways(): void
    {
        self::assertSame(
            [],
            array_values(array_intersect(EngineReading::NAMED_RECORDS, EngineReading::NOT_AN_IDENTITY)),
            'a dimension cannot both name somebody and name nobody',
        );
    }

    /**
     * Every dimension that labels its groups with a party's own name is an identity.
     *
     * The derived half, asserted rather than assumed: `customer`, `counterparty` and `supplier`
     * all read `dim_partner`/`dim_parent`'s `display_name` or `name`, or the fact row's own
     * `partner_name`, and a dimension added tomorrow that reads one of those is an identity
     * whether or not anyone writes it down.
     */
    #[Test]
    public function a_dimension_labelled_with_a_partys_own_name_is_identifying(): void
    {
        $party = [];

        foreach (DimensionRegistry::all() as $id => $definition) {
            if (EngineReading::labelsAParty($definition)) {
                $party[] = $id;
            }
        }

        // If this list ever empties, the pattern has stopped matching anything and the guard
        // below is vacuous.
        self::assertContains('customer', $party);
        self::assertContains('counterparty', $party);
        self::assertContains('supplier', $party);

        foreach ($party as $id) {
            self::assertContains(
                $id,
                EngineReading::identifyingSet(),
                "'{$id}' labels its groups with a party's own name and is not treated as an identity",
            );
        }
    }

    /**
     * A dimension that reaches a partner row is not thereby a party.
     *
     * The rule the first refuter proposed — every dimension whose expression mentions
     * `dim_partner` or `dim_parent` must be identifying — is too wide, and this records why it
     * was not adopted. `country` and `city` are read off the partner the fact points at and what
     * they return is "Kuwait" and "Hawalli". Tokenising those would withhold nothing from a
     * provider and would make a geographic breakdown unreadable.
     */
    #[Test]
    public function an_attribute_read_off_a_partner_row_is_not_an_identity(): void
    {
        foreach (['country', 'city'] as $id) {
            $definition = DimensionRegistry::get($id);

            self::assertTrue(
                $this->joinsPartners($definition),
                "'{$id}' no longer reaches a partner row, so this test no longer tests anything",
            );
            self::assertNotContains($id, EngineReading::identifyingSet());
        }
    }

    /**
     * Each identity has a record kind, and each kind a token letter.
     *
     * `kindOf()` answers `record` for anything it does not recognise, which `Minimiser::KINDS`
     * has no letter for and `route()` gives no href — safe, but it means a name is withheld
     * without a citation. A dimension that is *declared* an identity should not land there.
     */
    #[Test]
    public function every_declared_identity_has_a_kind_the_minimiser_can_tokenise(): void
    {
        foreach (EngineReading::identifyingSet() as $id) {
            $kind = EngineReading::kindOf($id);

            self::assertNotSame('record', $kind, "'{$id}' is an identity with no record kind of its own");
            self::assertArrayHasKey(
                $kind,
                Minimiser::KINDS,
                "'{$kind}' is not a kind the minimiser has a reference letter for",
            );
        }
    }

    private function joinsPartners(DimensionDefinition $definition): bool
    {
        foreach ($definition->expressions as $expression) {
            foreach (($expression['joins'] ?? []) as $join) {
                if (in_array($join['alias'], ['dim_partner', 'dim_parent'], true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
