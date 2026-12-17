<?php

declare(strict_types=1);

namespace Tests\Unit\Business;

use App\Domain\Business\RevenueCategory;
use App\Domain\Reporting\Definition\StatusLabels;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The export's words and the screen's words, held in step — the income half.
 *
 * `RevenueCategory::catalogue()` is the single definition of what a revenue category is called, and
 * `StatusLabels` repeats those words because an export has no app to translate a key. Repetition is
 * the cost of that, and this is what keeps it honest: a category added to the catalogue without a
 * label here would be exported as its own key, in one language, in a file an owner reads.
 */
final class RevenueCategoryLabelTest extends TestCase
{
    #[Test]
    public function every_revenue_category_has_an_export_label_in_both_languages(): void
    {
        $labels = StatusLabels::sets()[StatusLabels::REVENUE_CATEGORY];

        foreach (RevenueCategory::catalogue() as $id => $spec) {
            self::assertArrayHasKey($id, $labels, "`{$id}` is a category with no export label.");
            self::assertSame($spec['label'], $labels[$id]['en'], "`{$id}` is called two different things in English.");
            self::assertSame($spec['label_ar'], $labels[$id]['ar'], "`{$id}` is called two different things in Arabic.");
        }
    }

    #[Test]
    public function no_export_label_names_a_category_that_does_not_exist(): void
    {
        $labels = array_keys(StatusLabels::sets()[StatusLabels::REVENUE_CATEGORY]);

        self::assertSame([], array_diff($labels, RevenueCategory::all()));
    }

    #[Test]
    public function every_category_label_is_actually_translated(): void
    {
        // Not a tautology: a placeholder that copies the English into the Arabic field would pass
        // the first test in this file and leave an Arabic register reading "Product sales".
        foreach (RevenueCategory::catalogue() as $id => $spec) {
            self::assertNotSame($spec['label'], $spec['label_ar'], "`{$id}` has an untranslated Arabic label.");
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $spec['label_ar'], "`{$id}`'s Arabic label is not Arabic.");
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $spec['description_ar'], "`{$id}`'s Arabic description is not Arabic.");
        }
    }

    /**
     * No revenue category is a disclosure boundary, and this asserts the fact rather than assuming
     * it.
     *
     * §27 names payroll and nothing on the income side, so `ExpenseCategory::PAYROLL` carries a
     * permission and nothing here does. The day one does, three things have to follow it:
     * `FactSource::withoutWithheldRevenue()` already asks the catalogue, `BudgetSubject::extraPermission()`
     * already asks the catalogue, and whatever screen is then showing revenue by category has to as
     * well. This test is here so that day begins with a failure rather than a leak.
     */
    #[Test]
    public function no_revenue_category_is_behind_a_permission_of_its_own(): void
    {
        $behindAPermission = array_keys(array_filter(
            RevenueCategory::catalogue(),
            static fn (array $spec): bool => $spec['permission'] !== null,
        ));

        self::assertSame([], $behindAPermission);
    }

    /** Odoo types one of the ten and says nothing about the other nine. */
    #[Test]
    public function only_other_income_is_discoverable_from_odoos_own_account_types(): void
    {
        self::assertSame([RevenueCategory::OTHER_INCOME => ['income_other']], RevenueCategory::discoverable());

        foreach (array_keys(RevenueCategory::discoverable()) as $category) {
            self::assertContains($category, RevenueCategory::all(), 'a discoverable category that is not a category');
        }
    }

    /** The two defaults are different things and must not read as one. */
    #[Test]
    public function unclassified_revenue_and_other_income_are_not_called_the_same_thing(): void
    {
        $catalogue = RevenueCategory::catalogue();

        self::assertNotSame($catalogue[RevenueCategory::OTHER]['label'], $catalogue[RevenueCategory::OTHER_INCOME]['label']);
        self::assertNotSame($catalogue[RevenueCategory::OTHER]['label_ar'], $catalogue[RevenueCategory::OTHER_INCOME]['label_ar']);
    }
}
