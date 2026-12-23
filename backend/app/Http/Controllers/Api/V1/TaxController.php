<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Support\RefusedInBoth;
use App\Domain\Tax\EnabledTaxCategories;
use App\Domain\Tax\TaxCategory;
use App\Domain\Tax\TaxClassification;
use App\Domain\Tax\TaxConsistency;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Support\CompanyTaxView;
use App\Models\CompanyTaxSetting;
use App\Models\Tax;
use App\Models\TaxCategoryAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The tax configuration the owner controls, and the disagreements it has with Odoo.
 *
 * Nothing here writes to Odoo and nothing here changes a figure. A setting records the owner's
 * registration, whether the Reports Centre offers its tax section, and which return lines this
 * company files under; an assignment decides which line of a return a tax is grouped on. The
 * amounts stay exactly as Odoo posted them, including — especially — where the owner's settings
 * say they should not exist.
 *
 * Four controls this endpoint used to accept — `presentation`, `prices_include_tax`,
 * `show_tax_columns` and the tax setting's own `reporting_currency` — were validated, stored and
 * echoed back and read by nothing. The owner decided on 2026-12-19 to remove them rather than
 * invent a meaning for them, so they are no longer validated and no longer echoed. Their columns
 * stay; see `CompanyTaxSetting`.
 */
final class TaxController extends Controller
{
    public function __construct(
        private readonly CompanyContext $companies,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Every company in context: what the owner has said about its tax, what Odoo holds, and
     * which reporting categories each tax could honestly be assigned.
     */
    public function settings(): JsonResponse
    {
        $data = [];

        // `grantedCompanies()`, not the selected scope: this screen configures companies
        // rather than reporting on them, and the owner has to be able to record company B's
        // registration while looking at company A's dashboard. See `CompanyContext`.
        foreach ($this->companies->grantedCompanies() as $company) {
            $settings = CompanyTaxSetting::forCompany((int) $company->id);

            // The company's own taxes. The global scope is stepped around because the loop
            // runs over granted companies rather than selected ones, and `$company->id` comes
            // from `grantedCompanies()` — so the boundary is still the grant, applied here
            // explicitly, exactly as `FactSource` does for its joined aliases.
            $taxes = Tax::query()
                ->withoutCompanyScope()
                ->where('company_id', $company->id)
                ->orderBy('sequence')
                ->orderBy('id')
                ->get();

            $assigned = TaxCategoryAssignment::query()
                ->whereIn('tax_id', $taxes->pluck('id'))
                ->get()
                ->keyBy('tax_id');

            $data[] = [
                'company_id' => (int) $company->id,
                'company' => $company->displayName(),
                'currency' => $company->currency_code,
                'country' => $company->country_code,
                'settings' => [
                    'registration_state' => $settings->registration_state,
                    'registered_from' => $settings->registered_from?->toDateString(),
                    'registered_until' => $settings->registered_until?->toDateString(),
                    'registration_number' => $settings->registration_number,
                    'enabled_categories' => $settings->enabled_categories ?? TaxCategory::ALL,
                    'reports_visible' => (bool) $settings->reports_visible,
                    'note' => $settings->note,
                    'configured' => $settings->exists,
                ],
                ...CompanyTaxView::beside($settings),
                'taxes' => $taxes->map(fn (Tax $tax): array => [
                    'id' => (int) $tax->id,
                    'name' => $tax->name,
                    'invoice_label' => $tax->invoice_label,
                    'type_tax_use' => $tax->type_tax_use,
                    'amount_type' => $tax->amount_type,
                    'rate' => $tax->amount,
                    'active' => (bool) $tax->active,
                    'country' => $tax->country_code,
                    // What Odoo's record proves …
                    'classification' => $tax->classification,
                    'classification_label' => TaxClassification::label($tax->classification),
                    'classification_label_ar' => TaxClassification::labelAr($tax->classification),
                    // … and what the owner has declared on top of it, if anything.
                    'category' => $assigned->get($tax->id)?->category,
                    // Two narrowings, and they answer different questions: what Odoo's own
                    // record leaves open, and what this company's owner has said it files.
                    'category_candidates' => EnabledTaxCategories::narrow(
                        TaxCategory::candidatesFor($tax->classification),
                        $settings,
                    ),
                ])->all(),
            ];
        }

        return response()->json([
            'data' => $data,
            'meta' => [
                'states' => CompanyTaxSetting::STATES,
                /*
                 * The whole vocabulary, NOT this company's enabled subset — correcting the
                 * refuter's prescription, which asked for the meta list to be narrowed too.
                 * This list is what the `enabled_categories` control itself is drawn from, so
                 * narrowing it would make disabling a category irreversible: the owner who
                 * turned `reduced` off would never again be offered a chip to turn it back on.
                 * The narrowing that matters is per tax, above, where it is coherent — the
                 * enabled list is per company and this list is not.
                 */
                'categories' => array_map(fn (string $c): array => [
                    'id' => $c,
                    'label' => TaxCategory::label($c),
                    'label_ar' => TaxCategory::labelAr($c),
                ], TaxCategory::ALL),
                'note' => 'These settings record a registration and decide grouping. They never change a recorded amount: where a setting and Odoo disagree, both are kept and the disagreement is reported.',
                'note_ar' => 'تسجِّل هذه الإعدادات التسجيل الضريبي وتحدِّد التجميع، ولا تغيّر أي مبلغ مسجَّل. وعند اختلاف الإعداد عمّا في أودو، يُحتفظ بالاثنين ويُبلَّغ عن الاختلاف.',
            ],
        ]);
    }

    /** Record what the owner says about one company's tax. */
    public function updateSettings(Request $request, int $company): JsonResponse
    {
        // Configuration, so the question is whether this user may reach the company at all —
        // not whether it happens to be the one they are currently looking at.
        abort_unless($this->companies->isGranted($company), 404);

        $validated = $request->validate([
            'registration_state' => ['required', Rule::in(CompanyTaxSetting::STATES)],
            'registered_from' => ['nullable', 'date_format:Y-m-d'],
            'registered_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:registered_from'],
            'registration_number' => ['nullable', 'string', 'max:64'],
            'enabled_categories' => ['nullable', 'array'],
            'enabled_categories.*' => [Rule::in(TaxCategory::ALL)],
            'reports_visible' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $settings = CompanyTaxSetting::query()->firstOrNew(['company_id' => $company]);
        $before = $settings->getAttributes();

        $settings->fill([
            ...$validated,
            'company_id' => $company,
            'updated_by_user_id' => $request->user()?->id,
        ])->save();

        $this->audit->log('tax.settings.updated', $settings, [
            'before' => $before,
            'after' => $settings->getAttributes(),
        ], companyId: $company);

        return $this->settings();
    }

    /**
     * Declare which line of a return one tax is reported on, or withdraw the declaration.
     *
     * Only a category Odoo's own record leaves open is accepted. A tax recorded at 5% cannot
     * be filed as zero-rated here, because that would not be a reporting decision — it would
     * be a contradiction of the books.
     *
     * And only one of the return lines the owner enabled for this company. Two narrowings, two
     * refusals and two sentences: Odoo rules a category out, the owner declines to file one, and
     * saying the first when the second is true would blame the books for a configuration answer.
     */
    public function assignCategory(Request $request, int $tax): JsonResponse
    {
        /*
         * The id, not the model, for the same reason `updateSettings()` above takes one.
         *
         * Route model binding resolves through the global company scope, and that scope is the
         * current *selection* — one company. The screen that drew this control lists every tax of
         * every company the reader was **granted**, and so does the `isGranted()` check on the
         * next line. Binding the model therefore offered the control for every granted company
         * and answered 404 for all but the selected one, with the check that was written to be
         * the boundary sitting behind a binding that had already refused.
         *
         * The check below is the boundary now rather than dead code behind the binding, which is
         * why it must stay: dropping the scope without it would reach every company in the
         * mirror.
         */
        $tax = Tax::query()->withoutCompanyScope()->findOrFail($tax);

        abort_unless($this->companies->isGranted((int) $tax->company_id), 404);

        $validated = $request->validate([
            'category' => ['present', 'nullable', Rule::in(TaxCategory::ALL)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $category = $validated['category'] ?? null;

        if ($category !== null && ! in_array($category, TaxCategory::candidatesFor($tax->classification), true)) {
            throw new RefusedInBoth(
                'Odoo recorded this tax as '.TaxClassification::label($tax->classification).', which rules that category out.',
                'هذه الضريبة مسجَّلة في أودو على أنها «'.TaxClassification::labelAr($tax->classification).'»، ولا تصلح لها هذه الفئة.',
            );
        }

        /*
         * And the owner's own list, which is a separate refusal with a separate sentence: a
         * category Odoo leaves open but this company does not file under is a configuration
         * answer, not a contradiction of the books, and telling the owner that Odoo ruled it out
         * would be untrue.
         */
        $settings = CompanyTaxSetting::forCompany((int) $tax->company_id);

        if ($category !== null && ! in_array($category, EnabledTaxCategories::narrow(TaxCategory::ALL, $settings), true)) {
            throw new RefusedInBoth(
                TaxCategory::label($category).' is not one of the return lines enabled for this company.',
                '«'.TaxCategory::labelAr($category).'» ليست من بنود الإقرار المفعَّلة لهذه الشركة.',
            );
        }

        if ($category === null) {
            TaxCategoryAssignment::query()->where('tax_id', $tax->id)->delete();
            $this->audit->log('tax.category.cleared', $tax, companyId: (int) $tax->company_id);

            return $this->settings();
        }

        $assignment = TaxCategoryAssignment::query()->updateOrCreate(
            ['tax_id' => $tax->id],
            [
                'company_id' => $tax->company_id,
                'category' => $category,
                'note' => $validated['note'] ?? null,
                'assigned_by_user_id' => $request->user()?->id,
            ],
        );

        $this->audit->log('tax.category.assigned', $assignment, [
            'tax' => $tax->name,
            'category' => $category,
        ], companyId: (int) $tax->company_id);

        return $this->settings();
    }

    /**
     * Where the owner's statement and Odoo's record disagree, over one period.
     *
     * An empty list is a real answer — the two agree — and is returned as such rather than
     * as silence.
     */
    public function consistency(AnalyticsRequest $request, TaxConsistency $consistency): JsonResponse
    {
        $range = $request->dateRange();
        $findings = $consistency->findings($range);

        return response()->json([
            'data' => $findings,
            'meta' => [
                'range' => [
                    'preset' => $range->preset,
                    'start' => $range->start->toDateString(),
                    'end' => $range->end->toDateString(),
                ],
                'checked' => $this->companies->ids(),
                'agrees' => $findings === [],
                'note' => 'A finding is a disagreement to look at, not an error. None of them has changed a figure.',
                'note_ar' => 'الملاحظة هنا اختلاف يستحق النظر، لا خطأ. ولم تُغيِّر أيٌّ منها رقماً.',
            ],
        ]);
    }
}
