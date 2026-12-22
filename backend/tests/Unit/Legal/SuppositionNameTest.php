<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Domain\Legal\Tax\SaleAttribute;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What a rule is waiting for is asked in words, whichever of four places the words come from. */
final class SuppositionNameTest extends TestCase
{
    #[Test]
    public function the_curators_words_come_first_and_the_platforms_after_them(): void
    {
        self::assertSame(
            ['People on the payroll', 'المسجَّلون في الرواتب'],
            SuppositionName::called('staff', ['label' => 'People on the payroll', 'label_ar' => 'المسجَّلون في الرواتب', 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]),
        );

        self::assertSame(['Employees', 'عدد الموظفين'], SuppositionName::called('staff', ['fact_key' => LegalFactKey::EMPLOYEE_COUNT]));
        self::assertSame(['Legal form', 'الشكل القانوني'], SuppositionName::called(SuppositionName::ENTITY_FORM, []));
        self::assertSame(['Taxable turnover', 'المبيعات الخاضعة للضريبة'], SuppositionName::called('sold', ['derived_key' => DerivedFigure::TAXABLE_TURNOVER]));

        // Nobody named it, so it is asked under the rule's own name rather than an invented one.
        self::assertSame(['free zone', 'free zone'], SuppositionName::called('free_zone', []));
    }

    #[Test]
    public function every_property_of_a_sale_a_rule_can_read_has_a_name(): void
    {
        foreach (SaleAttribute::all() as $key) {
            [$en, $ar] = SuppositionName::called('anything', ['sale_key' => $key]);

            self::assertNotSame('anything', $en, $key.' has no name');
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $ar, $key.' has no Arabic name');
        }
    }

    #[Test]
    public function every_fact_a_rule_can_read_has_a_name(): void
    {
        // The catalogue, which is what a rule's inputs are checked against. What a document says about
        // itself is a statement about a piece of paper, and no rule may ask for it.
        self::assertSame([], array_intersect(LegalFactKey::all(), LegalFactKey::READ_FROM_DOCUMENTS));

        foreach (LegalFactKey::all() as $key) {
            [$en, $ar] = SuppositionName::called('anything', ['fact_key' => $key]);

            self::assertNotSame('anything', $en, $key.' has no name');
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $ar, $key.' has no Arabic name');
        }
    }
}
