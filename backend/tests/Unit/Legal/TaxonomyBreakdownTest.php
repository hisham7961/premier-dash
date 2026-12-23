<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Filings\InstanceCheck;
use App\Domain\Legal\Filings\TaxonomyReader;
use App\Domain\Reporting\Files\XbrlDocument;
use App\Domain\Reporting\Files\XbrlFact;
use App\Domain\Reporting\Files\XbrlFacts;
use App\Models\LegalTaxonomy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\Support\InventsATaxonomy;
use Tests\TestCase;

/**
 * What a taxonomy breaks down by axes of its own, written into a document and read back beside it.
 *
 * A figure filed for the wrong part says something untrue to an authority, so what is wrong is told by
 * the concept, the days and the member it is wrong with. The taxonomy is invented.
 */
final class TaxonomyBreakdownTest extends TestCase
{
    use DecidesWithoutADatabase;
    use InventsATaxonomy;

    #[Test]
    public function a_concept_is_broken_down_as_the_definition_links_state(): void
    {
        $breakdown = self::taxonomy()->dimensions();
        [$place, $scheme] = [self::part('PlaceAxis'), self::part('SchemeAxis')];

        // One member cannot be used, and the one that is meant where none is named is told apart.
        self::assertSame(
            [$place => ['typed' => false, 'default' => self::part('AllPlaces'), 'members' => [self::part('AllPlaces'), self::part('NorthPlace'), self::part('SouthPlace')], 'needed' => false]],
            $breakdown->axesOf(self::NAMESPACE.'#NetTax'),
        );
        self::assertSame(
            [$scheme => ['typed' => false, 'default' => null, 'members' => [self::part('CashScheme')], 'needed' => true]],
            $breakdown->axesOf(self::NAMESPACE.'#InputTax'),
        );
        self::assertSame([], $breakdown->axesOf(self::NAMESPACE.'#TaxOwed'));
    }

    /** @return iterable<string, array{0: string, 1: array<string, string>, 2: list<string>}> */
    public static function combinations(): iterable
    {
        yield 'no part, where none has to be named' => ['NetTax', [], []];
        yield 'one of its members' => ['NetTax', ['PlaceAxis' => 'NorthPlace'], []];
        yield 'the member that is meant anyway' => ['NetTax', ['PlaceAxis' => 'AllPlaces'], ['member_is_the_default:AllPlaces']];
        yield 'a member that may not be used' => ['NetTax', ['PlaceAxis' => 'ClosedPlace'], ['member_unknown:ClosedPlace']];
        yield 'an axis of another concept' => ['NetTax', ['SchemeAxis' => 'CashScheme'], ['axis_of_another_concept:SchemeAxis']];
        yield 'an axis nobody declared' => ['NetTax', ['TownAxis' => 'NorthPlace'], ['axis_unknown:TownAxis']];
        yield 'an axis that takes a value somebody types' => ['NetTax', ['BranchAxis' => 'NorthPlace'], ['axis_takes_a_value:BranchAxis']];
        yield 'no part, where one has to be named' => ['InputTax', [], ['axis_missing:SchemeAxis']];
        yield 'a part of what is not broken down' => ['TaxOwed', ['PlaceAxis' => 'NorthPlace'], ['concept_not_broken_down:TaxOwed']];
    }

    /**
     * @param  array<string, string>  $members
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('combinations')]
    public function only_what_the_taxonomy_allows_can_be_said(string $concept, array $members, array $problems): void
    {
        $keyed = [];

        foreach ($members as $axis => $member) {
            $keyed[self::part($axis)] = self::part($member);
        }

        self::assertSame($problems, self::taxonomy()->dimensions()->fit(self::NAMESPACE.'#'.$concept, $keyed)[0]);
    }

    #[Test]
    public function what_is_written_for_each_part_and_each_year_is_read_back_with_nothing_wrong(): void
    {
        $facts = [
            // All places, one of them, and all of them the year before: three contexts, and the sum binds in each apart.
            self::fact(0, 'OutputTax', '45.000'), self::fact(0, 'OutputTax', '45.000', ['PlaceAxis' => 'NorthPlace']),
            self::fact(1, 'NetTax', '39.000', year: 2025), self::fact(2, 'InputTax', '-6.000', ['SchemeAxis' => 'CashScheme']),
        ];

        foreach (['xbrl', 'ixbrl'] as $format) {
            $bytes = self::written($format, $facts);

            self::assertSame([], InstanceCheck::of($bytes, self::held()), $format);
            self::assertSame(4, substr_count($bytes, '<xbrli:context '), $format);
            // Each member in the place its table asks for.
            self::assertMatchesRegularExpression('~<xbrli:segment><xbrldi:explicitMember dimension="t\d:PlaceAxis">t\d:NorthPlace</xbrldi:explicitMember></xbrli:segment>~', $bytes);
            self::assertMatchesRegularExpression('~<xbrli:scenario><xbrldi:explicitMember dimension="t\d:SchemeAxis">t\d:CashScheme</xbrldi:explicitMember></xbrli:scenario>~', $bytes);
        }

        self::assertStringNotContainsString('xbrldi', self::written('xbrl', [self::fact(0, 'OutputTax', '45.000')]), 'nothing is said of members where there are none');
    }

    #[Test]
    public function what_is_wrong_names_the_concept_the_days_and_the_part(): void
    {
        $facts = [
            self::fact(0, 'NetTax', '39.000', ['PlaceAxis' => 'ClosedPlace']),
            self::fact(1, 'InputTax', '6.000'),
            self::fact(2, 'OutputTax', '45.000', ['PlaceAxis' => 'NorthPlace']),
            self::fact(3, 'OutputTax', '46.000', ['PlaceAxis' => 'NorthPlace']),
        ];
        $found = array_column(InstanceCheck::of(self::written('xbrl', $facts), self::held()), null, 'rule');

        self::assertSame(['dimension:NetTax', 'dimension:InputTax', 'contradiction:OutputTax'], array_keys($found));
        self::assertStringContainsString('November 2026, ClosedPlace', $found['dimension:NetTax']['message']);
        self::assertStringContainsString('SchemeAxis', $found['dimension:InputTax']['message']);
        self::assertStringContainsString('November 2026, NorthPlace', $found['contradiction:OutputTax']['message']);
        self::assertStringContainsString('NorthPlace', $found['contradiction:OutputTax']['message_ar']);

        $outOfPlace = str_replace('xbrli:segment', 'xbrli:scenario', self::written('xbrl', [self::fact(0, 'NetTax', '39.000', ['PlaceAxis' => 'NorthPlace'])]));
        self::assertSame(['dimension:NetTax'], array_column(InstanceCheck::of($outOfPlace, self::held()), 'rule'));
    }

    /** @param  array<string, string>  $members */
    private static function fact(int $row, string $name, string $value, array $members = [], int $year = 2026): XbrlFact
    {
        return new XbrlFact(
            row: $row, namespace: self::NAMESPACE, name: $name, value: $value, periodType: 'duration', from: $year.'-11-01', to: $year.'-11-30',
            scheme: 'http://identifiers.example.invalid', identifier: 'FIX-1', unit: 'currency', currency: 'KWD', decimals: '3',
            members: array_map(static fn (string $axis, string $member): array => [
                'axis_namespace' => self::PARTS, 'axis_name' => $axis, 'member_namespace' => self::PARTS, 'member_name' => $member,
                'container' => $axis === 'SchemeAxis' ? 'scenario' : 'segment',
            ], array_keys($members), array_values($members)),
        );
    }

    /** @param  list<XbrlFact>  $facts */
    private static function written(string $format, array $facts): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'parts');
        $named = new XbrlFacts(schema: self::ENTRY, column: 1, facts: $facts);
        $printed = array_values(array_column(array_map(static fn (XbrlFact $fact): array => [$fact->row, $fact->value], $facts), 1, 0));

        try {
            $format === 'xbrl'
                ? XbrlDocument::instance($path, $named, ['Invented'])
                : XbrlDocument::inline($path, $named, 'Invented', ['Name', 'Value'], ['text', 'money'], (static function () use ($printed) {
                    foreach ($printed as $value) {
                        yield ['Line', $value];
                    }
                })(), ['Invented'], arabic: false);

            return (string) file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    private static function part(string $name): string
    {
        return self::PARTS.'#'.$name;
    }

    private static function held(): LegalTaxonomy
    {
        return self::taxonomyHolding(['return.xsd' => self::schema(), 'return-cal.xml' => self::sums('1'), 'parts/parts.xsd' => self::parts(), 'parts/parts-def.xml' => self::breakdown()]);
    }

    private static function taxonomy(): TaxonomyReader
    {
        return TaxonomyReader::of(self::held());
    }
}
