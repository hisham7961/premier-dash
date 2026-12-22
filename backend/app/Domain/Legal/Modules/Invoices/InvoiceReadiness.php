<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Invoices;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Modules\Adapters\ExternalSourceRegistry;
use App\Domain\Legal\Modules\ComplianceModuleRegistry as Modules;
use App\Domain\Legal\Modules\Records\RecordDisclosure;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary as Words;
use App\Models\ComplianceRequirement;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which details an entity's own invoices lack, against what an approved rule says they need.
 *
 * What an invoice needs is a rule's to say, so without one this reports what is blank and claims
 * nothing about whether it matters. No invoice here is ever called cleared, reported or accepted:
 * that is a tax authority's answer, and no authority's network is connected.
 */
final readonly class InvoiceReadiness
{
    /** The last word of a rule that requires one detail: `e_invoicing.field.buyer_tax_number`. */
    private const RULE_FOR_A_FIELD = '/^e_invoicing\.field\.([a-z0-9_]+)$/';

    /**
     * The details the copy of Odoo can be asked about: its words, and the SQL that is true where it
     * is blank. `unknown` is true where the row that would say was never copied.
     *
     * @var array<string, array{en: string, ar: string, blank: string, unknown: string}>
     */
    private const FIELDS = [
        'invoice_number' => ['en' => 'Invoice number', 'ar' => 'رقم الفاتورة', 'blank' => "coalesce(nullif(trim(i.name), '/'), '') = ''", 'unknown' => 'false'],
        'issue_date' => ['en' => 'Issue date', 'ar' => 'تاريخ الإصدار', 'blank' => 'i.invoice_date is null', 'unknown' => 'false'],
        'seller_tax_number' => ['en' => "Seller's tax number", 'ar' => 'الرقم الضريبي للبائع', 'blank' => "coalesce(trim(c.vat), '') = ''", 'unknown' => 'false'],
        'buyer_name' => ['en' => "Buyer's name", 'ar' => 'اسم المشتري', 'blank' => "coalesce(trim(i.partner_name), '') = ''", 'unknown' => 'false'],
        'buyer_tax_number' => ['en' => "Buyer's tax number", 'ar' => 'الرقم الضريبي للمشتري', 'blank' => "p.id is not null and coalesce(trim(p.vat), '') = ''", 'unknown' => 'p.id is null'],
        'buyer_country' => ['en' => "Buyer's country", 'ar' => 'دولة المشتري', 'blank' => "p.id is not null and coalesce(trim(p.country_code), '') = ''", 'unknown' => 'p.id is null'],
        'buyer_address' => ['en' => "Buyer's address", 'ar' => 'عنوان المشتري', 'blank' => "p.id is not null and coalesce(trim(p.street), '') = '' and coalesce(trim(p.city), '') = ''", 'unknown' => 'p.id is null'],
        'line_descriptions' => ['en' => 'A description on every line', 'ar' => 'وصف لكل سطر', 'blank' => 'lines.held > 0 and lines.undescribed > 0', 'unknown' => 'coalesce(lines.held, 0) = 0'],
        'tax_breakdown' => ['en' => 'Tax by rate', 'ar' => 'الضريبة حسب النسبة', 'blank' => 'false', 'unknown' => 'i.amount_tax <> 0 and coalesce(taxes.held, 0) = 0'],
    ];

    /** The most invoices one answer lists. The counts cover every one of them. */
    public const MOST_LISTED = 100;

    /**
     * @param  list<int>  $mayRead  Companies whose invoices this reader may open. The rest are left out
     *                              of every count here, and how many they are is said.
     * @return array<string, mixed>
     */
    public function of(LegalEntity $entity, CarbonImmutable $from, CarbonImmutable $to, array $mayRead): array
    {
        $verified = EntityBooks::verifiedCompanies($entity);
        $companies = array_values(array_intersect($verified, $mayRead));
        $rules = $this->rulesOf($entity);
        $required = array_keys(array_filter($rules['fields'], static fn (array $rule): bool => $rule['required'] === true));

        $counts = $companies === [] ? null : $this->counts($companies, $from, $to, $required);
        $checked = (int) ($counts['checked'] ?? 0);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'companies' => count($companies),
            'companies_not_verified' => EntityBooks::proposedCompanyCount($entity),
            'checked' => $companies === [] ? null : $checked,
            'ready' => $this->ready($verified, $companies, $checked, $required, $counts),
            'mandates' => $rules['mandates'],
            'fields' => array_map(static fn (string $key): array => [
                'field' => $key,
                'label' => self::FIELDS[$key]['en'],
                'label_ar' => self::FIELDS[$key]['ar'],
                // True, false where a rule was read and does not ask, null where nobody has said.
                'required' => $rules['fields'][$key]['required'] ?? null,
                'requirement_id' => $rules['fields'][$key]['requirement_id'] ?? null,
                'blank' => $counts === null ? null : (int) $counts['blank_'.$key],
                'not_known' => $counts === null ? null : (int) $counts['unknown_'.$key],
            ], array_keys(self::FIELDS)),
            'cannot_check' => $rules['cannot_check'],
            'invoices' => $this->list($companies, $from, $to, $required),
            'withheld_companies' => count($verified) - count($companies),
            'clearance' => ExternalSourceRegistry::for(Modules::SOURCE_EINVOICING_NETWORK)->query([])->toArray(),
        ];
    }

    /**
     * What approved rules ask of an invoice, and since when the entity is asked at all.
     *
     * @return array{mandates: list<array<string, mixed>>, fields: array<string, array{required: bool|null, requirement_id: int}>, cannot_check: list<array<string, mixed>>}
     */
    private function rulesOf(LegalEntity $entity): array
    {
        $answer = ['mandates' => [], 'fields' => [], 'cannot_check' => []];

        $rows = ComplianceRequirement::query()
            ->where('legal_entity_id', $entity->id)
            ->where('module_key', Modules::E_INVOICING)
            ->current()
            ->with(['rule', 'ruleVersion', 'jurisdiction'])
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $line = [
                'requirement_id' => (int) $row->id,
                'title' => $row->title,
                'title_ar' => $row->title_ar ?? $row->title,
                'jurisdiction' => RecordDisclosure::place($row->jurisdiction),
                'applicability' => $row->applicability,
                'in_force_from' => $row->ruleVersion?->effective_from?->toDateString(),
            ];

            if (preg_match(self::RULE_FOR_A_FIELD, (string) $row->rule?->key, $named) !== 1) {
                $answer['mandates'][] = $line;

                continue;
            }

            if (! isset(self::FIELDS[$named[1]])) {
                // A rule asks for something the copy of Odoo does not hold. Said, not skipped.
                $answer['cannot_check'][] = $line;

                continue;
            }

            $answer['fields'][$named[1]] = [
                'required' => match ($row->applicability) {
                    Words::APPLIES => true,
                    Words::DOES_NOT_APPLY => false,
                    default => null,
                },
                'requirement_id' => (int) $row->id,
            ];
        }

        return $answer;
    }

    /**
     * @param  list<int>  $verified
     * @param  list<int>  $companies
     * @param  list<string>  $required
     * @param  array<string, int|string>|null  $counts
     */
    private function ready(array $verified, array $companies, int $checked, array $required, ?array $counts): Metric
    {
        if ($verified === []) {
            return Metric::unavailable(Unavailable::NO_ACTIVITY, 'No company in Odoo is verified as belonging to this legal entity, so it has no invoices to check.', [],
                'لا توجد شركة في أودو تأكد ارتباطها بهذا الكيان، فلا توجد فواتير لفحصها.');
        }

        if ($companies === []) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED, 'The invoices of this legal entity are in companies outside your access.', [],
                'فواتير هذا الكيان القانوني في شركات خارج صلاحيتك.');
        }

        if ($required === []) {
            return Metric::unavailable(Unavailable::NO_LEGAL_COVERAGE, 'No approved rule says which details an invoice needs here. The table shows what is blank, not what is required.', [],
                'لا توجد قاعدة معتمدة تحدد البيانات المطلوبة في الفاتورة هنا. يوضح الجدول ما هو فارغ، لا ما هو مطلوب.');
        }

        if ($checked === 0) {
            return Metric::unavailable(Unavailable::NO_ACTIVITY, 'No posted customer invoice falls in this period.', [], 'لا توجد فاتورة عميل مرحّلة في هذه الفترة.');
        }

        return Metric::ok((int) ($counts['ready'] ?? 0), ['of' => $checked, 'details_checked' => $required]);
    }

    /**
     * @param  list<int>  $companies
     * @param  list<string>  $required
     * @return array<string, int|string>
     */
    private function counts(array $companies, CarbonImmutable $from, CarbonImmutable $to, array $required): array
    {
        $select = ['count(*) as checked'];

        foreach (self::FIELDS as $key => $field) {
            $select[] = "count(*) filter (where {$field['blank']}) as blank_{$key}";
            $select[] = "count(*) filter (where {$field['unknown']}) as unknown_{$key}";
        }

        $lacking = self::lacking($required);
        $select[] = $lacking === null ? '0 as ready' : "count(*) filter (where not ({$lacking})) as ready";

        return (array) $this->invoices($companies, $from, $to)->selectRaw(implode(', ', $select))->first();
    }

    /**
     * The invoices that lack something required, or something at all where no rule says what is.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $required
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    private function list(array $companies, CarbonImmutable $from, CarbonImmutable $to, array $required): array
    {
        if ($companies === []) {
            return ['data' => [], 'total' => 0];
        }

        $shown = $required === [] ? array_keys(self::FIELDS) : $required;
        $lacking = $this->invoices($companies, $from, $to)->whereRaw((string) self::lacking($shown));

        $select = ['i.id', 'i.name', 'i.invoice_date', 'i.date', 'i.company_id', 'c.name as company_name'];

        foreach ($shown as $key) {
            $select[] = '('.self::FIELDS[$key]['blank'].") as blank_{$key}";
            $select[] = '('.self::FIELDS[$key]['unknown'].") as unknown_{$key}";
        }

        $rows = (clone $lacking)->selectRaw(implode(', ', $select))
            ->orderByDesc('i.date')->orderByDesc('i.id')->limit(self::MOST_LISTED)->get();

        return [
            'data' => $rows->map(static function (object $row) use ($shown): array {
                $at = static fn (string $what): array => array_values(array_filter($shown, static fn (string $key): bool => (bool) $row->{$what.'_'.$key}));

                return [
                    'id' => (int) $row->id,
                    // An unnamed invoice is known by its id. Odoo's own placeholder is not a number.
                    'number' => in_array($row->name, [null, '', '/'], true) ? null : $row->name,
                    'date' => $row->invoice_date ?? $row->date,
                    'company' => ['id' => (int) $row->company_id, 'name' => $row->company_name],
                    'blank' => $at('blank'),
                    'not_known' => $at('unknown'),
                ];
            })->all(),
            'total' => $lacking->count(),
        ];
    }

    /**
     * In brackets of its own: beside other conditions an open "or" would let go of them, and list the
     * invoices of every company there is.
     *
     * @param  list<string>  $fields
     */
    private static function lacking(array $fields): ?string
    {
        return $fields === [] ? null : '('.implode(' or ', array_map(
            static fn (string $key): string => '('.self::FIELDS[$key]['blank'].') or ('.self::FIELDS[$key]['unknown'].')',
            $fields,
        )).')';
    }

    /**
     * Posted customer invoices and credit notes of these companies, each with its own connection's
     * customer. Unscoped by company on purpose: which companies are asked about comes from the
     * entity, and the caller already holds that.
     *
     * @param  list<int>  $companies
     */
    private function invoices(array $companies, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return DB::table('invoices as i')
            ->join('companies as c', 'c.id', '=', 'i.company_id')
            ->leftJoin('partners as p', static function ($join): void {
                $join->on('p.odoo_connection_id', '=', 'i.odoo_connection_id')
                    ->whereRaw('p.odoo_id = coalesce(i.commercial_partner_odoo_id, i.partner_odoo_id)');
            })
            ->leftJoinLateral(DB::table('invoice_items as l')
                ->whereColumn('l.invoice_id', 'i.id')->whereNull('l.removed_at')->whereRaw("coalesce(l.display_type, 'product') = 'product'")
                ->selectRaw("count(*) as held, count(*) filter (where coalesce(trim(l.name), '') = '') as undescribed"), 'lines')
            ->leftJoinLateral(DB::table('invoice_taxes as t')
                ->whereColumn('t.invoice_id', 'i.id')->whereNull('t.removed_at')->selectRaw('count(*) as held'), 'taxes')
            ->whereIn('i.company_id', $companies)
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', ['out_invoice', 'out_refund'])
            ->whereNull('i.removed_at')
            ->whereDate('i.date', '>=', $from->toDateString())
            ->whereDate('i.date', '<=', $to->toDateString());
    }
}
