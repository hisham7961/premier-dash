<?php

declare(strict_types=1);

namespace Tests\Unit\Business;

use App\Domain\Business\ExpenseCategory;
use App\Domain\Reporting\Definition\StatusLabels;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The export's words and the screen's words, held in step.
 *
 * `ExpenseCategory::catalogue()` is the single definition of what an expense category is called.
 * `StatusLabels` repeats those words because an export has no app to translate a key: a register
 * that says `selling_and_marketing` where the screen says "مصروفات بيع وتسويق" is not the view it
 * claims to be.
 *
 * Repetition is the cost of that, and this is the test that keeps the repetition honest. A
 * category added to the catalogue without a label here would be exported as its own key — in one
 * language, in a file an owner reads — and nothing else in the suite would notice.
 */
final class ExpenseCategoryLabelTest extends TestCase
{
    #[Test]
    public function every_expense_category_has_an_export_label_in_both_languages(): void
    {
        $labels = StatusLabels::sets()[StatusLabels::EXPENSE_CATEGORY];

        foreach (ExpenseCategory::catalogue() as $id => $spec) {
            self::assertArrayHasKey($id, $labels, "`{$id}` is a category with no export label.");
            self::assertSame($spec['label'], $labels[$id]['en'], "`{$id}` is called two different things in English.");
            self::assertSame($spec['label_ar'], $labels[$id]['ar'], "`{$id}` is called two different things in Arabic.");
        }
    }

    #[Test]
    public function no_export_label_names_a_category_that_does_not_exist(): void
    {
        $labels = array_keys(StatusLabels::sets()[StatusLabels::EXPENSE_CATEGORY]);

        self::assertSame([], array_diff($labels, ExpenseCategory::all()));
    }

    #[Test]
    public function every_category_label_is_actually_translated(): void
    {
        // Not a tautology: a placeholder that copies the English into the Arabic field would pass
        // the first test in this file and leave an Arabic register reading "Payroll".
        foreach (ExpenseCategory::catalogue() as $id => $spec) {
            self::assertNotSame($spec['label'], $spec['label_ar'], "`{$id}` has an untranslated Arabic label.");
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $spec['label_ar'], "`{$id}`'s Arabic label is not Arabic.");
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $spec['description_ar'], "`{$id}`'s Arabic description is not Arabic.");
        }
    }

    #[Test]
    public function only_payroll_is_behind_a_permission_of_its_own(): void
    {
        // The disclosure boundary in §26/§27 is one category wide. If a second category acquires a
        // permission, `FactSource::withoutWithheldExpenses()` and `LedgerDisclosure`'s segment
        // table both need a matching arm, and neither is derived from this catalogue — so this
        // test exists to make the day that happens a failing test rather than a silent leak.
        $behindAPermission = array_keys(array_filter(
            ExpenseCategory::catalogue(),
            static fn (array $spec): bool => $spec['permission'] !== null,
        ));

        self::assertSame([ExpenseCategory::PAYROLL], $behindAPermission);
    }
}
