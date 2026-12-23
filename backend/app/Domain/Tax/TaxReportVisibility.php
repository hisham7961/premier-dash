<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use App\Domain\Access\CompanyContext;
use App\Models\CompanyTaxSetting;

/**
 * Whether the Reports Centre offers its tax section at all.
 *
 * `reports_visible` was collected per company, echoed back, labelled "Tax reports visible" and
 * read by nothing; `docs/v2/TAX.md` stated that it decided "whether tax is shown at all for this
 * company". The owner decided on 2026-12-19 that it should mean what it says, with the reading
 * below.
 *
 * This hides a shelf, not a figure. Nothing here changes an amount, and no report that is run
 * answers differently: a reader who has a tax report saved, scheduled or bookmarked still gets
 * the same figures from it. `TaxConsistency` and the tax settings screen are unaffected — the
 * owner has to be able to see what they have configured.
 */
final class TaxReportVisibility
{
    /** The Reports Centre sections this setting governs: what was recorded, and what the rules make of it. */
    public const CATEGORIES = ['tax', 'returns'];

    /**
     * True only when EVERY company in scope has its tax reports hidden.
     *
     * Every, not any, and the difference matters more than the feature does. The scope is the
     * reader's own selection, which they change freely. Under "any", a reader who added one
     * company with tax reports turned off to a combination of five would watch the tax section
     * disappear from a report covering the other four as well — so narrowing or widening the
     * scope would become a way to make tax figures vanish from a screen that still showed the
     * sales they were charged on. Hiding figures by choosing a scope is a worse property than
     * the one this setting was asked to fix, and it would be reached on the ordinary path.
     *
     * Under "every", the section goes only when there is no company in scope it could honestly
     * be about. A company nobody has configured counts as visible, because the default in
     * `CompanyTaxSetting::forCompany()` is visible and silence is not an instruction to hide.
     *
     * An empty scope is not hidden either: no company at all is not every company, and the
     * reports themselves already fail closed on an empty scope.
     *
     * And never while tax is on record for one of them. The owner decided afterwards that turning
     * tax off for a company must not take what it already owes, filed or paid out of the
     * statements, and a report nobody is offered is one nobody reads. The shelf stays, and says
     * why it does: {@see keptBecauseTaxIsOnRecord()}.
     */
    public static function taxCategoryIsHidden(?CompanyContext $companies = null): bool
    {
        $ids = ($companies ?? app(CompanyContext::class))->ids();

        return self::isTurnedOffFor($ids) && ! RecordedTax::existsFor($ids);
    }

    /** Whether the shelf is offered although every company in scope has it turned off. */
    public static function keptBecauseTaxIsOnRecord(?CompanyContext $companies = null): bool
    {
        $ids = ($companies ?? app(CompanyContext::class))->ids();

        return self::isTurnedOffFor($ids) && RecordedTax::existsFor($ids);
    }

    /** @param  list<int>  $ids */
    private static function isTurnedOffFor(array $ids): bool
    {
        if ($ids === []) {
            return false;
        }

        // Not company-scoped, so the ids above are the boundary and are applied here in full.
        $settings = CompanyTaxSetting::query()
            ->whereIn('company_id', $ids)
            ->get()
            ->keyBy('company_id');

        foreach ($ids as $id) {
            $setting = $settings->get($id);

            // No row, or a column the owner never answered, reads as visible.
            if ($setting === null || ($setting->reports_visible ?? true)) {
                return false;
            }
        }

        return true;
    }
}
