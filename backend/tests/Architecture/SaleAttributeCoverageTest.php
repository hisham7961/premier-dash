<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\SaleEvidence;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The sale catalogue, held from the other side.
 *
 * {@see SaleAttribute} declares what a rate rule may ask about a sale. Three separate pieces of
 * machinery have to agree with it — the query that reads each attribute out of the mirror, the
 * normaliser that renders it as the declared type, and the editor vocabulary a curator writes
 * against — and nothing in PHP makes them. An attribute added to the catalogue and to none of
 * them is a rule input that validates, stores, and then reads `unknown` for ever.
 *
 * So this is the guard: it fails on the commit that adds an attribute, naming what else to write,
 * rather than on the pack that first tries to use it.
 */
final class SaleAttributeCoverageTest extends TestCase
{
    #[Test]
    public function every_attribute_is_read_by_the_query_that_classifies_a_sale(): void
    {
        // Read off the source, which is what `DataQualityCoverageTest` does for the same reason:
        // the column map is private to the one method that uses it, and exposing it to be checked
        // would widen the class's surface to satisfy a test.
        $source = (string) file_get_contents(
            (string) (new ReflectionClass(RateDecision::class))->getFileName()
        );

        foreach (SaleAttribute::catalogue() as $key => $declared) {
            $constant = $this->constantFor($key);

            self::assertStringContainsString(
                'SaleAttribute::'.$constant.' =>',
                $source,
                "RateDecision does not read {$key}. Add it to the column map in salesBy(), or the "
                .'rule that declares it will read `unknown` for ever.'
            );
        }
    }

    #[Test]
    public function every_attribute_answers_a_type_the_normaliser_renders(): void
    {
        // `SaleEvidence::normalise` has a branch per type and a `default` arm that reports a gap.
        // An attribute whose type lands in that arm is unreadable, and the failure would surface
        // as an unexplained `unknown` rather than as this.
        $rendered = [RuleInputs::STRING, RuleInputs::COUNTRY_CODE, RuleInputs::BOOLEAN];

        foreach (SaleAttribute::catalogue() as $key => $declared) {
            self::assertContains(
                $declared['type'],
                $rendered,
                "{$key} declares the type {$declared['type']}, which SaleEvidence has no branch for. "
                .'Add one beside the others, or declare a type it renders.'
            );
        }
    }

    #[Test]
    public function every_attribute_says_where_it_is_read_from(): void
    {
        foreach (SaleAttribute::catalogue() as $key => $declared) {
            self::assertNotSame(
                '',
                trim($declared['read_from']),
                "{$key} does not say which column of the mirror answers it. Two readers who "
                .'disagree about that is exactly what the catalogue exists to prevent.'
            );
        }
    }

    #[Test]
    public function a_declared_vocabulary_is_the_whole_range_of_what_the_mirror_maps_to(): void
    {
        $kinds = SaleAttribute::catalogue()[SaleAttribute::PRODUCT_KIND]['values'];

        self::assertSame(
            array_values(array_unique(array_values(SaleAttribute::KINDS_FROM_ODOO))),
            $kinds,
            'The product kinds a pack may name and the kinds the mirror maps to must be one list. '
            .'A value in the map and not the vocabulary cannot be written into a rule; a value in '
            .'the vocabulary and not the map can never be matched.'
        );
    }

    #[Test]
    public function an_attribute_name_is_a_readable_lower_case_identifier(): void
    {
        foreach (SaleAttribute::all() as $key) {
            self::assertMatchesRegularExpression(
                '/^[a-z][a-z0-9_]{2,62}$/',
                $key,
                'A sale attribute is written into a stored rule and read back by a person.'
            );
        }
    }

    #[Test]
    public function the_catalogue_is_not_empty_and_every_entry_resolves(): void
    {
        self::assertNotSame([], SaleAttribute::all());

        foreach (SaleAttribute::all() as $key) {
            self::assertTrue(SaleAttribute::exists($key));
            self::assertNotNull(SaleAttribute::typeOf($key));
            self::assertTrue(SaleAttribute::answersType($key, (string) SaleAttribute::typeOf($key)));
        }

        self::assertFalse(SaleAttribute::exists('not_an_attribute'));
        self::assertNull(SaleAttribute::typeOf('not_an_attribute'));
        self::assertFalse(SaleAttribute::answersType('not_an_attribute', RuleInputs::STRING));
    }

    #[Test]
    public function a_rule_that_reads_no_sale_attribute_is_recognised_as_one(): void
    {
        self::assertFalse(SaleEvidence::readsASale([]));
        self::assertFalse(SaleEvidence::readsASale([
            'employees' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_SUPPLIED],
        ]));
        self::assertTrue(SaleEvidence::readsASale([
            'goods' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_SALE,
                'sale_key' => SaleAttribute::PRODUCT_CATEGORY,
            ],
        ]));
    }

    /** The constant whose value is this attribute, so a failure names what to write. */
    private function constantFor(string $key): string
    {
        foreach ((new ReflectionClass(SaleAttribute::class))->getConstants() as $name => $value) {
            if ($value === $key) {
                return $name;
            }
        }

        self::fail("No SaleAttribute constant holds '{$key}'.");
    }
}
