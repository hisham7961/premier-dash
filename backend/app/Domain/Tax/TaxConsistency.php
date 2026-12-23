<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\FiscalPosition;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Where the owner's statement about tax and Odoo's record of it disagree.
 *
 * The brief's rule is the whole reason this class exists: *a local setting that identifies a
 * company as non-tax-registered must not silently erase tax amounts actually recorded in
 * Odoo. Flag inconsistencies for review.* The temptation in a reporting tool is to let the
 * setting win, because then every screen is tidy. That hides the one thing worth knowing —
 * that the books and the owner's understanding of them have come apart.
 *
 * So nothing here changes a figure. Each finding names what was expected, what was recorded,
 * and the evidence for both, in English and Arabic, and the reports go on showing what Odoo
 * posted.
 *
 * A finding is not an error. Several are perfectly ordinary for a business that registered
 * part-way through a year, and the owner is the one who decides which matter.
 */
final class TaxConsistency
{
    /** Odoo recorded tax on a company the owner has marked as not registered. */
    public const RECORDED_WHILE_NOT_REGISTERED = 'recorded_tax_while_not_registered';

    /** The owner says registered, and Odoo recorded no tax at all in the period. */
    public const NONE_RECORDED_WHILE_REGISTERED = 'no_tax_recorded_while_registered';

    /** Tax was recorded on days before the registration the owner recorded began. */
    public const RECORDED_BEFORE_REGISTRATION = 'tax_recorded_before_registration';

    /**
     * Tax was recorded on days after the registration the owner recorded ended.
     *
     * The mirror image of the finding above, and it was missing: the settings have collected
     * `registered_until` since the tax work landed, `CompanyTaxSetting::registeredOn()` was
     * written to honour both ends of the window, and nothing called it. A company whose
     * registration lapsed and which went on posting tax raised nothing, while one that posted
     * tax a day before it began raised a high-severity finding.
     */
    public const RECORDED_AFTER_REGISTRATION_LAPSED = 'tax_recorded_after_registration_lapsed';

    /** The owner's registration number is not one Odoo holds on any fiscal position. */
    public const REGISTRATION_NUMBER_UNKNOWN_TO_ODOO = 'registration_number_unknown_to_odoo';

    /** Tax of a country was charged, and no registration in that country is on record. */
    public const RECORDED_WHERE_NOT_REGISTERED = 'recorded_tax_where_not_registered';

    /** Tax of a country was charged on days the registration held there does not cover. */
    public const RECORDED_OUTSIDE_REGISTRATION_THERE = 'tax_recorded_outside_the_registration_there';

    /** A registration was in force in a country and none of its tax was charged in the period. */
    public const NONE_RECORDED_WHERE_REGISTERED = 'no_tax_recorded_where_registered';

    /** The number on a registration is not the one Odoo holds for that country. */
    public const REGISTRATION_NUMBER_NOT_HELD_THERE = 'registration_number_not_held_for_that_country';

    /** Taxes that have been used but never assigned a reporting category. */
    public const UNMAPPED_TAXES = 'taxes_without_a_reporting_category';

    /** A tax recorded at zero, which Odoo cannot tell apart from an exemption. */
    public const AMBIGUOUS_ZERO_RATE = 'zero_rate_not_yet_distinguished';

    /** How many names a finding carries as an illustration. Never the count. */
    private const EXAMPLES = 20;

    /** The registrations a tax on sales is charged under, as the register names them. */
    public const ON_SALES = ['vat', 'gst', 'sales_tax'];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly LegalEntityContext $entities,
    ) {}

    /**
     * Every finding for the companies in context, over one period.
     *
     * @return list<array{
     *     code: string,
     *     severity: string,
     *     company_id: int,
     *     company: string,
     *     title: string,
     *     title_ar: string,
     *     detail: string,
     *     detail_ar: string,
     *     evidence: array<string, mixed>
     * }>
     */
    public function findings(DateRange $range): array
    {
        $findings = [];

        foreach ($this->companies->companies() as $company) {
            foreach ($this->forCompany((int) $company->id, (string) $company->name, $range) as $finding) {
                $findings[] = $finding;
            }

            // A registration is a legal record, so it opens to whoever may read the entity it is of.
            $entity = self::entityBehind((int) $company->id);

            if ($entity !== null && $this->entities->user()?->hasPermission(Permissions::LEGAL_VIEW) === true && $this->entities->isGranted($entity)) {
                array_push($findings, ...$this->registrationFindings((int) $company->id, (string) $company->name, $range));
            }
        }

        return $findings;
    }

    /**
     * The same findings for one named company, for a caller with no reader behind it.
     *
     * A scheduled audit runs as nobody, so the ambient scope is empty and `findings()` would answer
     * for no company at all. Every query below names this company, which is the boundary that
     * matters; who may read the answer is the caller's question.
     *
     * @return list<array<string, mixed>>
     */
    public function findingsFor(int $companyId, DateRange $range): array
    {
        $company = Company::query()->find($companyId, ['id', 'name']);

        return $company === null ? [] : $this->forCompany($companyId, (string) $company->name, $range);
    }

    /**
     * Where a company charged tax beside where its legal entity is registered for it, country by
     * country.
     *
     * The settings hold one statement about a company and no country, so they cannot say that tax of
     * one country was charged under a registration in another. The register of registrations can. Its
     * silence about the company's own country is not a finding while the settings answer for it:
     * that is judged above, and saying it twice would not make it twice as true.
     *
     * Who may read the answer is the caller's question. Every query here names this company, or the
     * one entity its books are verified as.
     *
     * @return list<array<string, mixed>>
     */
    public function registrationFindings(int $companyId, string $name, DateRange $range): array
    {
        $entity = self::entityBehind($companyId);

        if ($entity === null) {
            return [];
        }

        $home = strtoupper((string) DB::table('companies')->where('id', $companyId)->value('country_code'));
        $settings = CompanyTaxSetting::forCompany($companyId);
        $held = $this->registrationsByCountry($entity);
        $charged = $this->chargedByCountry($companyId);
        $currency = DB::table('companies')->where('id', $companyId)->value('currency_code');
        [$first, $last] = [$range->start->toDateString(), $range->end->toDateString()];
        $out = [];

        foreach ($charged as $country => $days) {
            $windows = $held[$country] ?? [];

            if ($country === '' || ($windows === [] && $country === $home && $settings->registration_state !== CompanyTaxSetting::UNKNOWN)) {
                continue;
            }

            if ($windows === []) {
                $found = self::added(array_filter($days, static fn (string $day): bool => $day >= $first && $day <= $last, ARRAY_FILTER_USE_KEY));

                if ($found['lines'] > 0) {
                    $out[] = $this->finding(
                        self::RECORDED_WHERE_NOT_REGISTERED, 'high', $companyId, $name,
                        'Tax is recorded for a country with no registration on record',
                        'توجد ضريبة مسجَّلة لدولة لا يوجد فيها تسجيل',
                        "Odoo posted {$this->lines($found)} of {$country} for {$name} in this period, and its legal record holds no tax registration there. Either the registration is missing from the record or the tax was charged by mistake.",
                        "سجَّل أودو لـ«{$name}» سطوراً ضريبية تخص {$country} في هذه الفترة، وعددها {$found['lines']}، ولا يتضمن سجلها القانوني تسجيلاً ضريبياً هناك. فإما أن التسجيل ناقص من السجل وإما أن الضريبة حُمِّلت خطأً.",
                        [...$found, 'currency' => $currency, 'country' => $country, ...self::scanned($range)],
                    );
                }

                continue;
            }

            $outside = self::added(array_filter(
                $days, static fn (string $day): bool => ! self::isCovered($windows, $day), ARRAY_FILTER_USE_KEY,
            ));

            if ($outside['lines'] > 0) {
                $spans = implode(', ', array_map(static fn (array $one): string => ($one['from'] ?? '…').' - '.($one['until'] ?? '…'), $windows));

                $out[] = $this->finding(
                    self::RECORDED_OUTSIDE_REGISTRATION_THERE, 'high', $companyId, $name,
                    'Tax is recorded outside the dates of the registration there',
                    'توجد ضريبة مسجَّلة خارج مدة التسجيل في تلك الدولة',
                    "Odoo posted {$this->lines($outside)} of {$country} for {$name} on days its registration there does not cover ({$spans}). Either the dates or the documents need review.",
                    "سجَّل أودو لـ«{$name}» سطوراً ضريبية تخص {$country} في أيام لا يغطيها تسجيلها هناك ({$spans})، وعددها {$outside['lines']}. تحتاج التواريخ أو المستندات إلى مراجعة.",
                    [
                        ...$outside, 'currency' => $currency, 'country' => $country,
                        'scanned' => 'every mirrored document, not only this period',
                        'scanned_ar' => 'كل مستند مُرحَّل، لا هذه الفترة وحدها',
                    ],
                );
            }
        }

        foreach ($held as $country => $windows) {
            $inForce = array_filter($windows, static fn (array $one): bool => ($one['from'] === null || $one['from'] <= $last) && ($one['until'] === null || $one['until'] >= $first));
            $within = static fn (array $days): array => self::added(array_filter($days, static fn (string $day): bool => $day >= $first && $day <= $last, ARRAY_FILTER_USE_KEY));

            // A line that names no country may be this country's, so nothing is said of its absence.
            $unplaced = $within($charged[''] ?? []);

            if ($inForce !== [] && $unplaced['lines'] === 0 && $within($charged[$country] ?? [])['lines'] === 0
                && ! ($country === $home && $settings->registration_state === CompanyTaxSetting::REGISTERED)) {
                $out[] = $this->finding(
                    self::NONE_RECORDED_WHERE_REGISTERED, 'medium', $companyId, $name,
                    'No tax was recorded for a country with a registration',
                    'لا توجد ضريبة مسجَّلة لدولة يوجد فيها تسجيل',
                    "{$name}'s legal entity is registered for tax in {$country}, and Odoo recorded no tax of that country for it in this period. That is ordinary where nothing was sold there, and worth checking otherwise.",
                    "الكيان القانوني لـ«{$name}» مسجَّل ضريبياً في {$country}، ولم يسجِّل أودو له ضريبة تخص تلك الدولة في هذه الفترة. هذا معتاد إن لم يُبع شيء هناك، ويستحق المراجعة فيما عدا ذلك.",
                    ['lines' => 0, 'amount' => '0', 'currency' => $currency, 'country' => $country, ...self::scanned($range)],
                );
            }

            $known = $this->numbersHeldFor($companyId, $country, $home);
            $strangers = array_values(array_filter(
                array_unique(array_column($windows, 'number')),
                static fn (string $number): bool => $number !== '' && $known !== [] && ! in_array($number, $known, true),
            ));

            if ($strangers !== []) {
                $out[] = $this->finding(
                    self::REGISTRATION_NUMBER_NOT_HELD_THERE, 'medium', $companyId, $name,
                    'The registration number is not the one Odoo holds for that country',
                    'رقم التسجيل ليس الرقم المحفوظ في أودو لتلك الدولة',
                    "The legal record gives {$name}'s legal entity a tax number in {$country} that Odoo does not hold for that country. Both are kept; neither has been changed.",
                    "يعطي السجل القانوني لكيان «{$name}» رقماً ضريبياً في {$country} لا يحمله أودو لتلك الدولة. يُحتفظ بالاثنين، ولم يُغيَّر أيٌّ منهما.",
                    ['known_to_odoo' => count($known), 'country' => $country],
                );
            }
        }

        return $out;
    }

    /** The one legal entity somebody verified a company's books as, or null where nobody has. */
    private static function entityBehind(int $companyId): ?int
    {
        $entity = DB::table('legal_entity_companies')
            ->where('company_id', $companyId)->where('link_state', 'verified')
            ->value('legal_entity_id');

        return $entity === null ? null : (int) $entity;
    }

    /**
     * The entity's registrations for a tax on sales, by country, with the days each covers.
     *
     * One that ended on a day nobody recorded covers nothing that can be stated, so it is left out
     * and not taken as open.
     *
     * @return array<string, list<array{from: string|null, until: string|null, number: string}>>
     */
    private function registrationsByCountry(int $entityId): array
    {
        $rows = DB::table('legal_entity_registrations as r')
            ->join('jurisdictions as j', 'j.id', '=', 'r.jurisdiction_id')
            ->where('r.legal_entity_id', $entityId)
            ->whereIn('r.tax_domain', self::ON_SALES)
            ->whereNotNull('j.country_code')
            ->where(static fn ($q) => $q
                ->whereIn('r.status', ['active', 'suspended'])
                ->orWhere(static fn ($ended) => $ended->whereIn('r.status', ['deregistered', 'expired'])->whereNotNull('r.effective_to')))
            ->orderBy('r.effective_from')->orderBy('r.id')
            ->selectRaw('j.country_code, coalesce(r.effective_from, r.registered_on) as effective_from, r.effective_to, r.number')
            ->get();

        $held = [];

        foreach ($rows as $row) {
            $held[strtoupper((string) $row->country_code)][] = [
                'from' => $row->effective_from, 'until' => $row->effective_to, 'number' => self::normalised($row->number),
            ];
        }

        return $held;
    }

    /**
     * Every posted tax line of the company, by the country its tax belongs to and by day.
     *
     * The country is the one Odoo gives the tax, or its group where the tax gives none. A line with
     * neither is under an empty name, which is not the company's own country.
     *
     * @return array<string, array<string, array{lines: int, amount: string}>>
     */
    private function chargedByCountry(int $companyId): array
    {
        $rows = DB::table('invoice_taxes as t')
            ->leftJoin('taxes as x', 'x.id', '=', 't.tax_id')
            ->leftJoin('tax_groups as g', 'g.id', '=', 't.tax_group_id')
            ->where('t.company_id', $companyId)
            ->whereNull('t.removed_at')
            ->where('t.move_state', 'posted')
            ->whereIn('t.move_type', ['out_invoice', 'out_refund', 'out_receipt'])
            ->whereNotNull('t.invoice_date')
            ->selectRaw("upper(coalesce(x.country_code, g.country_code, '')) as country, t.invoice_date as day, count(*) as lines, coalesce(sum(t.tax_amount_company * t.sign), 0) as amount")
            ->groupBy('country', 't.invoice_date')
            ->orderBy('t.invoice_date')
            ->get();

        $charged = [];

        foreach ($rows as $row) {
            $charged[(string) $row->country][(string) $row->day] = ['lines' => (int) $row->lines, 'amount' => (string) $row->amount];
        }

        return $charged;
    }

    /** @return list<string> */
    private function numbersHeldFor(int $companyId, string $country, string $home): array
    {
        $numbers = FiscalPosition::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereNull('removed_at')->where('active', true)
            ->where('country_code', $country)->whereNotNull('foreign_vat')
            ->pluck('foreign_vat')->all();

        if ($country === $home) {
            $numbers[] = DB::table('companies')->where('id', $companyId)->value('vat');
        }

        return array_values(array_filter(array_map(self::normalised(...), $numbers), static fn (string $one): bool => $one !== ''));
    }

    /** @param  list<array{from: string|null, until: string|null}>  $windows */
    private static function isCovered(array $windows, string $day): bool
    {
        foreach ($windows as $one) {
            if (($one['from'] === null || $one['from'] <= $day) && ($one['until'] === null || $one['until'] >= $day)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array{lines: int, amount: string}>  $days
     * @return array{lines: int, amount: string}
     */
    private static function added(array $days): array
    {
        $amount = BigDecimal::zero();

        foreach ($days as $day) {
            $amount = $amount->plus($day['amount']);
        }

        return ['lines' => array_sum(array_column($days, 'lines')), 'amount' => (string) $amount];
    }

    /** @param  array{lines: int, amount: string}  $tax  how many lines, inside an English sentence */
    private function lines(array $tax): string
    {
        return $tax['lines'].' tax '.Str::plural('line', $tax['lines']);
    }

    /** @return array{scanned: string, scanned_ar: string} */
    private static function scanned(DateRange $range): array
    {
        return ['scanned' => self::scannedRange($range, null, null), 'scanned_ar' => self::scannedRangeAr($range, null, null)];
    }

    /** One number, however somebody spaced it. */
    private static function normalised(?string $number): string
    {
        return strtoupper((string) preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $number));
    }

    /** @return list<array<string, mixed>> */
    private function forCompany(int $companyId, string $name, DateRange $range): array
    {
        $settings = CompanyTaxSetting::forCompany($companyId);
        $recorded = $this->recordedTax($companyId, $range);
        $out = [];

        if ($settings->registration_state === CompanyTaxSetting::NOT_REGISTERED && $recorded['lines'] > 0) {
            $out[] = $this->finding(
                self::RECORDED_WHILE_NOT_REGISTERED, 'high', $companyId, $name,
                'Tax is recorded for a company marked as not registered',
                'توجد ضريبة مسجَّلة على شركة محدَّدة كغير مسجَّلة ضريبياً',
                "Odoo posted {$this->lines($recorded)} in this period for {$name}, which the settings describe as not registered for tax. The recorded amounts are shown as posted; the setting has not been applied to them.",
                "سجَّل أودو في هذه الفترة سطوراً ضريبية لـ«{$name}»، وعددها {$recorded['lines']}، وهي محدَّدة في الإعدادات كغير مسجَّلة ضريبياً. تُعرض المبالغ كما سُجِّلت، ولم يُطبَّق الإعداد عليها.",
                $recorded,
            );
        }

        if ($settings->registration_state === CompanyTaxSetting::REGISTERED && $recorded['lines'] === 0) {
            $out[] = $this->finding(
                self::NONE_RECORDED_WHILE_REGISTERED, 'medium', $companyId, $name,
                'No tax was recorded for a registered company',
                'لا توجد ضريبة مسجَّلة لشركة مسجَّلة ضريبياً',
                "{$name} is marked as registered for tax, and Odoo recorded no tax at all in this period. That is ordinary for a period of only zero-rated or exempt supplies, and worth checking otherwise.",
                "«{$name}» محدَّدة كمسجَّلة ضريبياً، ولم يسجِّل أودو أي ضريبة في هذه الفترة. هذا معتاد في فترة مبيعاتها كلها بنسبة صفر أو معفاة، ويستحق المراجعة فيما عدا ذلك.",
                $recorded,
            );
        }

        if ($settings->registration_state === CompanyTaxSetting::REGISTERED && $settings->registered_from !== null) {
            $registered = $settings->registered_from->toDateString();
            $before = $this->recordedTax($companyId, $range, before: $registered);

            if ($before['lines'] > 0) {
                $out[] = $this->finding(
                    self::RECORDED_BEFORE_REGISTRATION, 'high', $companyId, $name,
                    'Tax is recorded before the registration date',
                    'توجد ضريبة مسجَّلة قبل تاريخ التسجيل',
                    "Odoo posted {$this->lines($before)} dated before ".PeriodName::day($registered, 'en').", the date the settings give for {$name}'s registration. Either the date or the documents need review.",
                    "سجَّل أودو سطوراً ضريبية، عددها {$before['lines']}، بتاريخ سابق لـ".PeriodName::day($registered, 'ar')."، وهو تاريخ التسجيل المحدَّد لـ«{$name}» في الإعدادات. يحتاج التاريخ أو المستندات إلى مراجعة.",
                    $before,
                );
            }
        }

        /*
         * The other end of the same window. `registeredOn()` is the method that knows about
         * both ends, so it is asked rather than `registered_until` compared here: a company
         * still registered on the last day of the period has not lapsed within it, whatever
         * date the setting carries, and a period entirely before the end date raises nothing.
         *
         * Gated on REGISTERED like the opening boundary above: a company the owner has marked
         * as not registered raises RECORDED_WHILE_NOT_REGISTERED already, and two findings about
         * one state would be the same sentence twice.
         */
        if ($settings->registration_state === CompanyTaxSetting::REGISTERED
            && $settings->registered_until !== null
            && ! $settings->registeredOn($range->end->toDateString())) {
            $after = $this->recordedTax($companyId, $range, after: $settings->registered_until->toDateString());

            if ($after['lines'] > 0) {
                $lapsed = $settings->registered_until->toDateString();

                $out[] = $this->finding(
                    self::RECORDED_AFTER_REGISTRATION_LAPSED, 'high', $companyId, $name,
                    'Tax is recorded after the registration ended',
                    'توجد ضريبة مسجَّلة بعد انتهاء التسجيل',
                    "Odoo posted {$this->lines($after)} dated after ".PeriodName::day($lapsed, 'en').", the date the settings give for the end of {$name}'s registration. Either the date or the documents need review.",
                    "سجَّل أودو سطوراً ضريبية، عددها {$after['lines']}، بتاريخ لاحق لـ".PeriodName::day($lapsed, 'ar')."، وهو تاريخ انتهاء تسجيل «{$name}» المحدَّد في الإعدادات. يحتاج التاريخ أو المستندات إلى مراجعة.",
                    $after,
                );
            }
        }

        if ($settings->registration_number !== null && $settings->registration_number !== '') {
            $known = FiscalPosition::query()
                ->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->whereNull('removed_at')
                ->whereNotNull('foreign_vat')
                ->pluck('foreign_vat')
                ->all();

            if ($known !== [] && ! in_array($settings->registration_number, $known, true)) {
                $out[] = $this->finding(
                    self::REGISTRATION_NUMBER_UNKNOWN_TO_ODOO, 'medium', $companyId, $name,
                    'The registration number is not one Odoo holds',
                    'رقم التسجيل غير موجود في أودو',
                    "The settings give a tax registration number for {$name} that none of its fiscal positions in Odoo carries. Both are kept; neither has been changed.",
                    "تُعطي الإعدادات رقم تسجيل ضريبي لـ«{$name}» لا يحمله أي وضع ضريبي لها في أودو. يُحتفظ بالاثنين، ولم يُغيَّر أيٌّ منهما.",
                    ['known_to_odoo' => count($known)],
                );
            }
        }

        $unmapped = $this->unmappedTaxes($companyId);

        if ($unmapped['count'] > 0) {
            $out[] = $this->finding(
                self::UNMAPPED_TAXES, 'low', $companyId, $name,
                'Some taxes have no reporting category yet',
                'بعض الضرائب بلا فئة تقريرية بعد',
                "{$unmapped['count']} of {$name}'s taxes have not been assigned a reporting category. Their amounts are reported, grouped as not categorised, until one is chosen.",
                "لم تُسنَد فئة تقريرية إلى {$unmapped['count']} من ضرائب «{$name}». تُعرَض مبالغها ضمن «غير مصنّف» إلى أن تُختار فئة.",
                $unmapped,
            );
        }

        $ambiguous = $this->ambiguousZeroRates($companyId);

        if ($ambiguous['count'] > 0) {
            $out[] = $this->finding(
                self::AMBIGUOUS_ZERO_RATE, 'low', $companyId, $name,
                'A zero rate has not been distinguished from an exemption',
                'لم يُميَّز بعد بين النسبة الصفرية والإعفاء',
                "{$ambiguous['count']} of {$name}'s taxes are recorded at exactly zero. Odoo does not distinguish a zero-rated supply from an exempt one, so this report cannot either until the category is chosen.",
                "{$ambiguous['count']} من ضرائب «{$name}» مسجَّلة بنسبة صفر تماماً. لا يميّز أودو بين التوريد بنسبة صفر والتوريد المعفى، ولا يستطيع هذا التقرير التمييز بينهما قبل اختيار الفئة.",
                $ambiguous,
            );
        }

        return $out;
    }

    /**
     * What Odoo actually posted. `before` narrows it to documents dated earlier than a day,
     * which is how a registration date is checked against the books.
     *
     * @return array{lines: int, amount: string, currency: ?string}
     */
    private function recordedTax(
        int $companyId,
        DateRange $range,
        ?string $before = null,
        ?string $after = null,
    ): array {
        $query = DB::table('invoice_taxes')
            ->where('company_id', $companyId)
            ->whereNull('removed_at')
            ->where('move_state', 'posted');

        /*
         * `before` and `after` are the registration boundaries, and both are asked about the
         * whole history rather than the period: a registration that ended in March is still a
         * registration that ended, and tax posted in April is the finding whether or not April
         * is in the range on screen. The range bounds the ordinary count only.
         *
         * `after` is strict — a line dated ON the last day of registration is inside it, which
         * is what `registeredOn()` says too.
         */
        if ($before !== null) {
            $query->whereNotNull('invoice_date')->where('invoice_date', '<', $before);
        } elseif ($after !== null) {
            $query->whereNotNull('invoice_date')->where('invoice_date', '>', $after);
        } else {
            $query->whereBetween('invoice_date', [$range->start->toDateString(), $range->end->toDateString()]);
        }

        $row = $query->selectRaw('count(*) as lines, coalesce(sum(tax_amount_company::numeric * sign), 0) as amount')
            ->first();

        return [
            'lines' => (int) ($row->lines ?? 0),
            // A string, because this is money and no float touches it on the way out.
            'amount' => (string) ($row->amount ?? '0'),
            'currency' => DB::table('companies')->where('id', $companyId)->value('currency_code'),
            // What was actually looked at, in both languages, beside what was found in it.
            //
            // Two of these checks deliberately ignore the period the reader chose — a
            // registration that began in June is a fact about the books, not about a month —
            // and the report they sit in is period-filtered and says so in its methodology.
            // So a reader narrowing the review to January could not tell whether a listed
            // finding belonged to January. Now each finding carries the range it was found in,
            // which is the only place a reader can learn it per finding rather than per report.
            'scanned' => self::scannedRange($range, $before, $after),
            'scanned_ar' => self::scannedRangeAr($range, $before, $after),
        ];
    }

    /**
     * The range `recordedTax()` just read, as a sentence.
     *
     * Deliberately literal about the whole-history cases: "every mirrored document" is the
     * claim, and a reader checking a finding against a month has to see that it is not one.
     */
    private static function scannedRange(DateRange $range, ?string $before, ?string $after): string
    {
        return match (true) {
            $before !== null => 'every mirrored document dated before '.$before.', not only this period',
            $after !== null => 'every mirrored document dated after '.$after.', not only this period',
            default => $range->start->toDateString().' to '.$range->end->toDateString(),
        };
    }

    private static function scannedRangeAr(DateRange $range, ?string $before, ?string $after): string
    {
        return match (true) {
            $before !== null => 'كل مستند مُرحَّل بتاريخ سابق لـ'.$before.'، لا هذه الفترة وحدها',
            $after !== null => 'كل مستند مُرحَّل بتاريخ لاحق لـ'.$after.'، لا هذه الفترة وحدها',
            default => 'من '.$range->start->toDateString().' إلى '.$range->end->toDateString(),
        };
    }

    /** @return array{count: int, examples: list<string>} */
    private function unmappedTaxes(int $companyId): array
    {
        return $this->uncategorised($companyId);
    }

    /** How many of a company's taxes nobody has placed on a line of a return. */
    public function unsortedTaxes(int $companyId): int
    {
        return $this->unmappedTaxes($companyId)['count'];
    }

    /** @return array{count: int, examples: list<string>} */
    private function ambiguousZeroRates(int $companyId): array
    {
        return $this->uncategorised($companyId, TaxClassification::ZERO_OR_EXEMPT);
    }

    /**
     * Active taxes of this company with no reporting category: how many, and some of their names.
     *
     * The count is a `count(*)` over the predicate and the names are a separate, capped read.
     * Both methods above used to return `count($names)` from a query already limited to twenty,
     * so an owner with twenty-five uncategorised taxes was told there were twenty and could not
     * size the job before starting it — while the settings screen beside the finding listed all
     * twenty-five. `Quality\Checks\UnavailableTaxData` had the right shape one directory away;
     * this is that shape, and the key is `examples` for the same reason: a sample is not a set.
     *
     * One builder for both findings, because the two predicates differed only by the
     * classification clause and nothing stopped them drifting apart.
     *
     * @return array{count: int, examples: list<string>}
     */
    private function uncategorised(int $companyId, ?string $classification = null): array
    {
        $scoped = fn (): Builder => DB::table('taxes')
            ->leftJoin('tax_category_assignments', 'tax_category_assignments.tax_id', '=', 'taxes.id')
            ->where('taxes.company_id', $companyId)
            ->whereNull('taxes.removed_at')
            ->where('taxes.active', true)
            ->when($classification !== null, fn ($q) => $q->where('taxes.classification', $classification))
            ->whereNull('tax_category_assignments.id');

        $names = $scoped()
            ->orderBy('taxes.sequence')
            ->limit(self::EXAMPLES)
            ->pluck('taxes.name')
            ->all();

        return [
            'count' => $scoped()->count('taxes.id'),
            'examples' => array_map(strval(...), $names),
        ];
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @return array<string, mixed>
     */
    private function finding(
        string $code,
        string $severity,
        int $companyId,
        string $company,
        string $title,
        string $titleAr,
        string $detail,
        string $detailAr,
        array $evidence,
    ): array {
        return [
            'code' => $code,
            'severity' => $severity,
            'company_id' => $companyId,
            'company' => $company,
            'title' => $title,
            'title_ar' => $titleAr,
            'detail' => $detail,
            'detail_ar' => $detailAr,
            'evidence' => $evidence,
        ];
    }
}
