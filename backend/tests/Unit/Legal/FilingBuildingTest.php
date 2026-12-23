<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Filings\FilingChecks;
use App\Domain\Legal\Filings\FilingContent;
use App\Domain\Legal\Filings\FilingContents;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Filings\FilingLine;
use App\Domain\Legal\Filings\FilingSheet;
use App\Domain\Money\Money;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalFormDefinition;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\TestCase;

/**
 * How a filing is put together from the figures, the record and what somebody typed.
 *
 * The form, the entity and the amounts are made up, and the figures are handed over instead of
 * being worked out. What matters is that a field nobody could fill says why, and is never a zero.
 */
final class FilingBuildingTest extends TestCase
{
    use DecidesWithoutADatabase;

    #[Test]
    public function every_field_holds_what_was_found_or_says_that_nothing_was(): void
    {
        $lines = self::filing()->lines;

        self::assertSame([
            // From the record of the entity. The second is not on it.
            ['A1', FilingLine::FILLED, 'FIX-1', null],
            ['A2', FilingLine::UNAVAILABLE, null, null],
            // 45.0005 lies between two fils and goes up. An estimate is an amount too, and so is nothing owed.
            ['B1', FilingLine::FILLED, '45.001', 'KWD'],
            ['B2', FilingLine::FILLED, '6.000', 'KWD'],
            ['B3', FilingLine::FILLED, '0.000', 'KWD'],
            // Somewhere between two amounts, not known at all, and no longer worked out here.
            ['B4', FilingLine::UNAVAILABLE, null, null],
            ['B5', FilingLine::UNAVAILABLE, null, null],
            ['B6', FilingLine::UNMAPPED, null, null],
            // Typed, typed as an amount, and left blank: once where it has to be there and once where it does not.
            ['C1', FilingLine::FILLED, 'A made-up name', null],
            ['C2', FilingLine::FILLED, '12.500', 'KWD'],
            ['C3', FilingLine::UNANSWERED, null, null],
            ['C4', FilingLine::UNANSWERED, null, null],
            // Nobody has said where it comes from.
            ['D1', FilingLine::UNMAPPED, null, null],
        ], array_map(static fn (FilingLine $line): array => [$line->key, $line->state, $line->value, $line->currency], $lines));

        foreach ($lines as $line) {
            self::assertSame($line->isFilled(), $line->why === null, $line->key.' is empty without a reason, or filled with one');
            self::assertSame($line->isFilled(), $line->whyAr === null, $line->key.' gives its reason in one language');
        }

        self::assertSame('Worked out from half of the month.', $lines[3]->basis, 'an estimate was filed as if it were a count');
        self::assertStringContainsString('range', (string) $lines[5]->why);
        self::assertStringContainsString('No approved rate is in force.', (string) $lines[6]->why);
    }

    #[Test]
    public function a_form_with_a_field_open_is_incomplete_and_the_field_is_named(): void
    {
        $content = self::filing();
        $said = FilingChecks::ofFields($content);

        self::assertSame(FilingChecks::INCOMPLETE, $said['outcome']);
        self::assertSame(
            // The blank that may be blank is an answer. A field from nowhere holds the filing whatever the form says of it.
            ['unavailable:A2', 'unavailable:B4', 'unavailable:B5', 'unmapped:B6', 'unanswered:C3', 'unmapped:D1'],
            array_column($said['findings'], 'rule'),
        );
        self::assertStringStartsWith('Field C3: ', $said['findings'][4]['message']);
        self::assertStringStartsWith('الخانة C3: ', $said['findings'][4]['message_ar']);

        // A file with a blank for a person can be made and shows it. One without a figure it needs cannot.
        self::assertSame(['unavailable:B4', 'unavailable:B5'], array_column(FilingSheet::refusals($content), 'code'));

        $whole = self::filing(only: ['A1', 'B1', 'B2', 'B3', 'C1', 'C2', 'C4']);
        self::assertSame([FilingChecks::COMPLETE, []], [FilingChecks::ofFields($whole)['outcome'], FilingChecks::ofFields($whole)['findings']]);
        self::assertSame([], FilingSheet::refusals($whole));
    }

    #[Test]
    public function the_same_amounts_under_another_version_of_the_law_are_another_filing(): void
    {
        $first = self::filing()->digest();

        self::assertSame($first, self::filing()->digest(), 'built twice from the same things it came out as two');
        self::assertNotSame($first, self::filing(ruleVersionIds: [8])->digest());
        self::assertNotSame($first, self::filing(taxed: '45.0015')->digest());
        // Both go up to 45.001, which is what is filed.
        self::assertSame($first, self::filing(taxed: '45.0006')->digest());
    }

    /**
     * @param  list<int>  $ruleVersionIds
     * @param  list<string>|null  $only  the fields of the form, by their keys
     */
    private static function filing(string $taxed = '45.0005', array $ruleVersionIds = [7], ?array $only = null): FilingContent
    {
        $field = static fn (string $key, string $type, string $source, ?string $from = null, bool $required = true): array => [
            'key' => $key, 'label' => 'Field '.$key, 'label_ar' => 'الخانة '.$key, 'type' => $type, 'source' => $source, 'from' => $from, 'required' => $required,
        ];
        $fields = [
            $field('A1', 'text', 'fact', 'entity.tax_identification_number'),
            $field('A2', 'date', 'fact', 'entity.formation_date'),
            $field('B1', 'money', 'figure', 'fixture.taxed'),
            $field('B2', 'money', 'figure', 'fixture.estimated'),
            $field('B3', 'money', 'figure', 'fixture.nothing'),
            $field('B4', 'money', 'figure', 'fixture.between'),
            $field('B5', 'money', 'figure', 'fixture.unknown'),
            $field('B6', 'money', 'figure', 'fixture.given_up'),
            $field('C1', 'text', 'answer'),
            $field('C2', 'money', 'answer'),
            $field('C3', 'text', 'answer'),
            $field('C4', 'text', 'answer', required: false),
            $field('D1', 'text', 'none', required: false),
        ];
        $form = (new LegalFormDefinition)->forceFill([
            'fields' => array_values(array_filter($fields, static fn (array $one): bool => $only === null || in_array($one['key'], $only, true))),
        ]);

        return (new FilingContents(self::figures($taxed, $ruleVersionIds)))->of((new LegalFiling)->forceFill([
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30',
            'answers' => ['C1' => 'A made-up name', 'C2' => '12.500', 'C3' => ' '],
        ])
            ->setRelation('form', $form)
            ->setRelation('company', (new Company)->forceFill(['currency_code' => 'KWD']))
            ->setRelation('legalEntity', (new LegalEntity)->forceFill(['tax_identification_number' => 'FIX-1']))
            ->setRelation('jurisdiction', self::inventedPlace()));
    }

    /** @param  list<int>  $ruleVersionIds */
    private static function figures(string $taxed, array $ruleVersionIds): FilingFigures
    {
        $figures = [
            'fixture.taxed' => Metric::ok(Money::of($taxed, 'KWD')),
            'fixture.estimated' => Metric::estimated(Money::of('6', 'KWD'), 'Worked out from half of the month.', basisAr: 'حُسب من نصف الشهر.'),
            'fixture.nothing' => Metric::ok(Money::of('0', 'KWD')),
            'fixture.between' => Metric::range(Money::of('1', 'KWD'), Money::of('2', 'KWD'), 'Two rules bound it.', basisAr: 'تحدّه قاعدتان.'),
            'fixture.unknown' => Metric::missing(Unavailable::NO_RATE_RULE_IN_FORCE, 'No approved rate is in force.', 'لا نسبة معتمدة سارية.'),
        ];

        return new class($figures, $ruleVersionIds) implements FilingFigures
        {
            /**
             * @param  array<string, Metric>  $figures
             * @param  list<int>  $ruleVersionIds
             */
            public function __construct(private readonly array $figures, private readonly array $ruleVersionIds) {}

            public function catalogue(): array
            {
                return array_map(static fn (): array => ['label' => 'x', 'label_ar' => 'س', 'group' => 'x', 'group_ar' => 'س'], $this->figures);
            }

            public function of(array $names, Company|LegalEntity $book, string $from, string $to, ?Jurisdiction $place = null): array
            {
                return ['figures' => array_intersect_key($this->figures, array_flip($names)), 'currency' => 'KWD', 'rule_version_ids' => $this->ruleVersionIds];
            }

            public function reportsBehind(array $names): array
            {
                return [];
            }

            public function mayRead(User $reader, array $names): bool
            {
                return true;
            }

            public function mayReadAFiling(User $reader, array $names): bool
            {
                return true;
            }
        };
    }
}
