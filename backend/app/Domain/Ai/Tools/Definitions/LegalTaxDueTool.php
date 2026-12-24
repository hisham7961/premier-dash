<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\TaxesOwed;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\OtherTaxPosition;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Legal\Tax\TaxRecordKind;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Collection;

/**
 * What tax is due and what is expected, with the recorded figure and the worked-out one kept apart.
 *
 * Four engines answer it and none is asked twice: `TaxPosition` for the tax on sales, posted and
 * worked out; `OtherTaxPosition` for the rest; and the register of what is owed for the returns
 * handed in, the payments and what is left. They sit in columns of their own. What an approved rule
 * comes to is never written over what the books recorded, and never called a posted amount.
 */
final class LegalTaxDueTool implements AiTool, OpensMore
{
    /** Three years of monthly returns, which is as far as one page of the tax centre reads. */
    private const MOST_DAYS = 1096;

    public function __construct(
        private readonly TaxPosition $position,
        private readonly OtherTaxPosition $others,
        private readonly TaxesOwed $owed,
        private readonly EntityClock $clock,
    ) {}

    public function key(): string
    {
        return 'legal_tax_due';
    }

    public function purpose(): string
    {
        return 'What tax a legal entity owes over a period and what is expected, for each tax and each '
            .'filing period: what the books posted, what an approved rule comes to, what the return that '
            .'was handed in or the authority’s assessment says, what was paid and what is left, whether it '
            .'is recorded, estimated or settled, with the day it falls due and the rule version behind '
            .'each worked-out figure. Use it for "what tax is due", "what will we owe" and '
            .'"how much VAT for the quarter". The period is required: ask for it if the reader named none.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'description' => 'First day of the period, as YYYY-MM-DD.'],
                'to' => ['type' => 'string', 'description' => 'Last day of the period, as YYYY-MM-DD.'],
            ],
            'required' => ['from', 'to'],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        // The page's own. Which of the two figures the reader may see is settled below, figure by
        // figure, and a reader who may see neither is refused by name.
        return Permissions::LEGAL_VIEW;
    }

    public function opens(array $arguments): array
    {
        return [...TaxDisclosure::RECORDED, ...TaxDisclosure::MODELLED];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        [$from, $to] = LegalGround::period($arguments, self::MOST_DAYS);
        $disclosure = TaxDisclosure::visibleTo($context->user);

        if (! $disclosure->allowsAnything()) {
            // Both halves take the permission to see amounts of tax, so that is the one to ask for first.
            throw ToolRefused::notPermitted(
                $context->user->hasPermission(Permissions::TAX_VIEW_EXPOSURE) ? Permissions::FINANCE_VIEW_TAX : Permissions::TAX_VIEW_EXPOSURE,
                $context->user,
            );
        }

        $entities = LegalGround::entities();
        $arabic = $context->isArabic();
        $several = $entities->count() > 1;
        $read = $entities->map(fn (LegalEntity $entity): array => $this->read($entity, $from, $to, $context, $disclosure))->values();
        $versions = LegalGround::versions($read->flatMap(static fn (array $one): array => $one['versions']));
        $figures = $read->flatMap(static fn (array $one): array => $one['worked_out']);
        $settled = $read->every(static fn (array $one): bool => $one['ambiguous'] === [] && $one['unverified'] === 0)
            && $figures->every(static fn (Metric $figure): bool => $figure->isAvailable());
        $days = $read->reduce(static fn (array $all, array $one): array => $all + $one['read_for'], []);
        $grounding = LegalGround::decide($versions, $to, $settled, days: $days);
        $rows = $read->flatMap(fn (array $one): array => $this->rows($one, $versions, $from, $to, $arabic))->values();

        $disclosed = LegalGround::disclosure(
            evidence: $this->citations($read, $versions, $arabic),
            versions: $versions,
            grounding: $grounding,
            basis: [
                'en' => 'The taxes an approved rule charges in the entity’s own places, and the filing periods on its record.',
                'ar' => 'الضرائب التي تفرضها قاعدة معتمدة في أماكن الكيان، وفترات الإقرار المسجَّلة له.',
            ],
            lawAsOf: $to,
            dataAsOf: LegalGround::booksReadAt($read->flatMap(static fn (array $one): array => $one['companies'])->all()),
            assumptions: [[
                'en' => 'What was worked out is what the approved rules come to on the sales and purchases in the books. It is not a return and it was not posted.',
                'ar' => 'المبلغ المحتسب هو ما تؤدي إليه القواعد المعتمدة على مبيعات الدفاتر ومشترياتها. وهو ليس إقراراً ولم يُرحَّل.',
            ]],
            missing: LegalGround::joined(
                LegalGround::whyMissing($read->flatMap(static fn (array $one): array => $one['figures'])),
                $this->unverified($read),
                LegalGround::notAllOf(LegalGround::leftOut($entities)),
            ),
            days: $days,
        );

        return new ToolResult(
            data: [
                'period' => ['from' => $from, 'to' => $to],
                'grounding' => LegalGround::told($grounding, $arabic),
                'columns' => LegalGround::columns($several, [
                    ['tax', 'Tax', 'الضريبة', 'dimension'],
                    ['period', 'Period', 'الفترة', 'dimension'],
                    ['due_on', 'Due on', 'تاريخ الاستحقاق', 'dimension'],
                    ['kind', 'Recorded or estimated', 'مسجَّل أم مقدَّر', 'dimension'],
                    ['posted', 'Posted in the books', 'المُرحَّل في الدفاتر', 'metric'],
                    ['worked_out', 'Worked out from approved rules', 'المحتسب من القواعد المعتمدة', 'metric'],
                    ['on_the_return', 'On the return or the assessment', 'في الإقرار أو الربط', 'metric'],
                    ['left', 'Left to pay', 'المتبقي للسداد', 'metric'],
                    ['rule', 'Rule version', 'نسخة القاعدة', 'dimension'],
                ]),
                'rows' => $rows->all(),
                'findings' => $read->map(static fn (array $one): array => EngineReading::plain($one['told']))->all(),
                'disclosure' => $disclosed->toArray(),
            ],
            classification: Classification::CONFIDENTIAL,
            entities: [
                ...LegalGround::identities($entities, $arabic),
                // Books an entity keeps itself are no company, and the entity is named already.
                ...$read->flatMap(static fn (array $one): array => $one['owed'])->whereNotNull('book_id')->unique('book_id')
                    ->map(static fn (array $row): array => ['kind' => 'company', 'id' => $row['book_id'], 'name' => $row['book']])->values()->all(),
            ],
            sources: $this->citations($read, $versions, $arabic),
            note: LegalDisclosure::statement(),
            direction: 'Keep the columns apart: what was posted, what the rules come to, what the return or the assessment says and '
                .'what is left are four different figures and are never added, averaged or substituted for one another. Call the '
                .'worked-out figure an estimate from the rule version beside it, never the tax that was charged or filed. A recorded '
                .'liability stays owed until it is paid or a documented event ends it: never call it gone because a register is turned '
                .'off or a registration ended, and never conclude from either that nothing is due. Where a figure is not '
                .'available give the reason in `findings` and do not write a zero. Do not say that the law makes a tax '
                .'due unless grounding.state is "grounded": without it, say that a return or an assessment records it as owed.',
        );
    }

    /**
     * One entity, from the engines its tax pages read.
     *
     * @return array<string, mixed>
     */
    private function read(LegalEntity $entity, string $from, string $to, ToolContext $context, TaxDisclosure $disclosure): array
    {
        $sales = $this->position->for($entity, $from, $to, $disclosure);
        $others = array_filter(
            $this->others->for($entity, $from, $to, $disclosure)['taxes'],
            static fn (array $tax): bool => $tax['rules_in_force'] !== [] || $tax['rules_ambiguous'] !== [],
        );
        $owed = $this->owed->of($entity, $from, $to, $context->user);
        $rules = [
            'sales' => array_column($sales['basis']['rates_in_force'], 'rule_version_id'),
            ...array_map(static fn (array $tax): array => array_column($tax['rules_in_force'], 'rule_version_id'), $others),
        ];
        $workedOut = [];

        if ($rules['sales'] !== []) {
            $workedOut[] = $sales['figures']['tax_estimated'];
        }

        foreach ($others as $tax) {
            $workedOut[] = $tax['estimated'];
        }

        return [
            'entity' => $entity,
            'companies' => EntityBooks::verifiedCompanies($entity),
            'today' => $this->clock->today($entity)->toDateString(),
            'sales' => $sales,
            'others' => $others,
            'owed' => $owed,
            'rules' => $rules,
            'versions' => array_merge(...array_values($rules)),
            // The first day of the period each version was the law, by its id.
            'read_for' => array_column(
                array_merge($sales['basis']['rates_in_force'], ...array_values(array_column($others, 'rules_in_force'))), 'from', 'rule_version_id',
            ),
            'worked_out' => $workedOut,
            'figures' => [$sales['figures']['tax_net'], ...$workedOut, ...array_column($owed, 'outstanding')],
            'ambiguous' => [...$sales['basis']['rules_ambiguous'], ...array_merge(...array_values(array_column($others, 'rules_ambiguous')))],
            'unverified' => (int) $sales['basis']['companies_excluded_unverified'],
            'told' => [
                'legal_entity_id' => (int) $entity->id,
                'entity' => $entity->displayName($context->isArabic() ? 'ar' : 'en'),
                'tax_on_sales' => ['tax' => $sales['tax'], 'currency' => $sales['currency'], ...$sales['figures']],
                'rates_in_force' => $sales['basis']['rates_in_force'],
                'rate_changed_on' => $sales['basis']['rate_changed_on'],
                // Whether each group is in the estimate or left out, by which rule, or why nobody can say.
                'sales_taxed_under_a_registration_abroad' => array_map(static fn (array $row): array => [
                    'place' => $row['place'][$context->isArabic() ? 'name_ar' : 'name'], 'treatment' => $row['treatment'],
                    'why' => $row['why'][$context->isArabic() ? 'ar' : 'en'], 'rules' => $row['rules'],
                    'sales' => $row['base'], 'tax_at_home' => $row['tax_at_home'], 'tax_there' => $row['tax_there'],
                    'may_be_counted_in_both' => $row['may_be_in_both'],
                ], $sales['sales_under_another_tax']['rows']),
                'two_versions_claim_the_same_dates' => $sales['basis']['rules_ambiguous'],
                'companies_left_out_because_nobody_verified_them' => (int) $sales['basis']['companies_excluded_unverified'],
                'other_taxes' => array_values(array_map(static fn (array $tax): array => [
                    'tax' => $tax['tax'], 'base' => $tax['base'], 'worked_out' => $tax['estimated'],
                    'rules_in_force' => array_map(static fn (array $rule): array => array_diff_key($rule, ['applies' => true]), $tax['rules_in_force']),
                ], $others)),
                'on_the_register' => $owed,
            ],
        ];
    }

    /**
     * One line for each tax and period.
     *
     * The tax on sales has a posted figure for the period that was asked about; the register has its
     * own periods. Where both speak of the same tax for the same days, out of one set of books, it is
     * one line.
     *
     * @param  array<string, mixed>  $read
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @return list<array<string, mixed>>
     */
    private function rows(array $read, Collection $versions, string $from, string $to, bool $arabic): array
    {
        // Books an entity keeps itself are one set too, and what was recorded over them stays with them
        // once a company on Odoo is confirmed.
        $oneBook = count(array_unique([...$read['companies'], ...array_column($read['owed'], 'book_id')])) <= 1;
        $lines = [];

        $lines[$read['sales']['tax'].'|'.$from.'|'.$to] = [
            'tax' => $arabic ? TaxDomain::labelAr($read['sales']['tax']) : TaxDomain::label($read['sales']['tax']),
            'from' => $from, 'to' => $to, 'due_on' => null,
            'posted' => $read['sales']['figures']['tax_net'],
            'worked_out' => $read['sales']['figures']['tax_estimated'],
            'on_the_return' => null, 'left' => null, 'rules' => $read['rules']['sales'],
        ];

        foreach ($read['others'] as $key => $tax) {
            $lines[$key.'|'.$from.'|'.$to] = [
                'tax' => $arabic ? TaxDomain::labelAr($key) : TaxDomain::label($key),
                'from' => $from, 'to' => $to, 'due_on' => null,
                'posted' => null, 'worked_out' => $tax['estimated'], 'on_the_return' => null, 'left' => null, 'rules' => $read['rules'][$key],
            ];
        }

        foreach ($read['owed'] as $index => $row) {
            $key = $row['tax'].'|'.$row['from'].'|'.$row['to'];
            $same = $oneBook && isset($lines[$key]) ? $key : 'register|'.$index;
            $stated = in_array($row['basis'], ['filed', 'assessed'], true);
            $lines[$same] = [
                ...($lines[$same] ?? ['posted' => null, 'worked_out' => null, 'rules' => []]),
                'tax' => ($arabic ? $row['label_ar'].'، '.$row['place_ar'] : $row['label'].', '.$row['place']).($oneBook ? '' : ' ('.match (true) {
                    $row['book_id'] !== null => $row['book'],
                    default => $arabic ? 'دفاتره الخاصة' : 'its own books',
                }.')'),
                'from' => $row['from'], 'to' => $row['to'], 'due_on' => $row['due_on'],
                'kind' => $arabic ? $row['kind_label_ar'] : $row['kind_label'],
                'on_the_return' => $stated ? $row['due'] : null,
                'left' => $row['outstanding'],
            ];

            // The register works out some taxes that the position of the period does not, such as one on profit.
            if (! $stated && ($lines[$same]['worked_out'] === null || (! $lines[$same]['worked_out']->isAvailable() && $row['due']->isAvailable()))) {
                $lines[$same]['worked_out'] = $row['due'];
                $lines[$same]['rules'] = $read['rules'][$row['tax'] === $read['sales']['tax'] ? 'sales' : $row['tax']] ?? [];
            }
        }

        return array_values(array_map(static fn (array $line): array => [
            'group' => [
                'entity' => $read['entity']->displayName($arabic ? 'ar' : 'en'),
                'tax' => $line['tax'],
                'period' => $line['from'].' – '.$line['to'],
                'due_on' => $line['due_on'] ?? ($arabic ? 'لا تاريخ مسجَّل' : 'no day on record'),
                // A line that only the engines speak of has no record of its own behind it.
                'kind' => $line['kind'] ?? TaxRecordKind::named(TaxRecordKind::ESTIMATED_OBLIGATION)[$arabic ? 'label_ar' : 'label'],
                'rule' => self::called($line['rules'], $versions, $arabic),
            ],
            'metrics' => [
                'posted' => ($line['posted'] ?? self::none('Nothing here reads a posted amount of this tax.', 'لا يُقرأ هنا مبلغ مُرحَّل لهذه الضريبة.'))->jsonSerialize(),
                'worked_out' => ($line['worked_out'] ?? self::none('Nothing was worked out for this line.', 'لم يُحتسب شيء لهذا السطر.'))->jsonSerialize(),
                'on_the_return' => ($line['on_the_return'] ?? self::none('No return for these days is on record.', 'لا يوجد إقرار مسجَّل عن هذه الأيام.'))->jsonSerialize(),
                'left' => ($line['left'] ?? self::none('No return or payment for these days is on record.', 'لا يوجد إقرار ولا سداد مسجَّل عن هذه الأيام.'))->jsonSerialize(),
            ],
        ], $lines));
    }

    /** @param  Collection<int, LegalRuleVersion>  $versions */
    private static function called(array $ids, Collection $versions, bool $arabic): string
    {
        $named = $versions->whereIn('id', $ids)->map(static fn (LegalRuleVersion $version): string => trim(
            ($arabic ? ($version->rule->title_ar ?: $version->rule->title) : $version->rule->title).' ('.$version->version_label.')',
        ))->all();

        return $named === [] ? ($arabic ? 'لا قاعدة معتمدة' : 'no approved rule') : implode($arabic ? '، ' : ', ', $named);
    }

    private static function none(string $en, string $ar): Metric
    {
        return Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, $en, [], $ar);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $read
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @return list<array<string, mixed>>
     */
    private function citations(Collection $read, Collection $versions, bool $arabic): array
    {
        $out = [];

        foreach ($read as $one) {
            $entity = $one['entity'];
            $out[] = LegalGround::citeEntity($entity, $arabic);

            foreach ($one['owed'] as $row) {
                $label = ($arabic ? $row['label_ar'] : $row['label']).' '.$row['from'].' – '.$row['to'];

                if ($row['duty_id'] !== null) {
                    $out['duty-'.$row['duty_id']] = LegalGround::cite('legal_obligation', $row['duty_id'], $label, (int) $entity->id);
                }

                if ($row['filing_id'] !== null) {
                    $out['filing-'.$row['filing_id']] = LegalGround::cite('legal_filing', $row['filing_id'], $label, (int) $entity->id);
                }
            }
        }

        return [...array_values($out), ...LegalGround::citeRules($versions, $arabic)];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $read
     * @return array{en: string, ar: string}|null
     */
    private function unverified(Collection $read): ?array
    {
        $count = $read->sum(static fn (array $one): int => $one['unverified']);

        return $count === 0 ? null : [
            'en' => $count.' set of books is proposed as this entity’s and nobody has verified it, so it was left out.',
            'ar' => 'توجد دفاتر مقترح ربطها بالكيان ولم يتحقق منها أحد، فتُركت خارج الحساب. عددها '.$count.'.',
        ];
    }
}
