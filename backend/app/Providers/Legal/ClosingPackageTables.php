<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\KpiDefinitions;
use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ValueType;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Money\Money;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportColumn;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\Definition\StatusLabels;
use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\ReportExecutor;
use App\Domain\Reporting\ReportFile;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Support\ArtifactClass;
use App\Models\Approval;
use App\Models\CalculationArtifact;
use Carbon\CarbonImmutable;
use Generator;

/**
 * The tables of a package, written from the figures a close was given on.
 *
 * Everything here is read out of the stored snapshot and nothing is worked out again, so the same
 * snapshot gives the same tables however the books have moved since. What is not in the snapshot is
 * handed in: who signed, and what is on record about the entity.
 */
final readonly class ClosingPackageTables
{
    /** @var array<string, mixed> */
    private array $answer;

    public function __construct(
        private ReportExecutor $executor,
        private CalculationArtifact $snapshot,
        private bool $arabic,
    ) {
        $this->answer = $snapshot->answer();
    }

    /**
     * @param  list<array<string, mixed>>  $chain  the reviews and approvals of the period, newest first
     * @return list<BundledTable>
     */
    public function audit(array $chain): array
    {
        return $this->indexed([
            $this->checklist(),
            $this->checks(),
            $this->missingData(),
            // Only where something was: a package of a close without exceptions says nothing about any.
            ...(($this->answer['accepted_as_missing'] ?? []) === [] ? [] : [$this->acceptedAsMissing()]),
            $this->statement('trial_balance'),
            $this->statement('balance_sheet'),
            $this->statement('profit_and_loss'),
            $this->statement('cash_flow_statement'),
            $this->bankAndCash(),
            // Figures kept before the bank's statement was read beside the books hold nothing of one.
            ...(($this->answer['bank_and_cash']['statements'] ?? null) === null ? [] : [$this->bankStatements()]),
            $this->tax(),
            $this->workingPaper(),
            $this->rules(),
            $this->traces(),
            $this->measures(),
            $this->documents(),
            $this->signatures($chain),
            $this->references(),
        ]);
    }

    /**
     * @param  array<string, list<array<string, mixed>>>|null  $governance  null when no entity is confirmed for the books
     * @return list<BundledTable>
     */
    public function annual(?array $governance): array
    {
        return $this->indexed([
            $this->statement('balance_sheet'),
            $this->statement('profit_and_loss'),
            $this->statement('cash_flow_statement'),
            ...$this->governance($governance),
        ]);
    }

    /**
     * The tables with a list of them in front: what each one is, and what it was made from.
     *
     * @param  list<BundledTable>  $tables
     * @return list<BundledTable>
     */
    private function indexed(array $tables): array
    {
        $rules = PackVersions::named((array) $this->answer['rules']);
        $rows = [];

        foreach ($tables as $position => $table) {
            $rows[] = [
                'file' => ReportWriter::memberName($position + 2, $table),
                'document' => $table->title,
                'from' => $this->answer['period']['from'],
                'to' => $this->answer['period']['to'],
                'rules' => $rules ?? $this->say('No rule applied', 'لم تُطبَّق قاعدة'),
                // Enough to tell two apart. The whole of it is in the manifest and beside each signature.
                'figures' => substr((string) $this->snapshot->payload_digest, 0, 12),
            ];
        }

        return [
            new BundledTable('contents', $this->say('Contents', 'المحتويات'), $this->columns([
                'file' => ['File', 'الملف', 'text'],
                'document' => ['Document', 'المستند', 'text'],
                'from' => ['From', 'من', 'date'],
                'to' => ['To', 'إلى', 'date'],
                'rules' => ['Rules used', 'القواعد المستخدمة', 'text'],
                'figures' => ['Made from the stored figures', 'أُعدَّ من الأرقام المحفوظة', 'text'],
            ]), $rows),
            ...$tables,
        ];
    }

    private function checklist(): BundledTable
    {
        return new BundledTable('checklist', $this->say('Closing checklist', 'قائمة الإقفال'), $this->columns([
            'step' => ['Step', 'الخطوة', 'text'],
            'required' => ['Required', 'مطلوبة', 'text'],
            'done' => ['Done', 'أُنجزت', 'text'],
            'by' => ['By', 'بواسطة', 'text'],
            'at' => ['When', 'متى', 'text'],
            'evidence' => ['Evidence', 'الدليل', 'text'],
            'note' => ['Note', 'ملاحظة', 'text'],
        ]), array_map(fn (array $item): array => [
            'step' => $this->text($item, 'label'),
            'required' => $this->yes((bool) $item['blocking']),
            'done' => $this->yes((bool) $item['complete']),
            'by' => $item['completed_by'],
            'at' => self::moment($item['completed_at']),
            'evidence' => $item['evidence_reference'],
            'note' => $item['note'],
        ], $this->answer['checklist']['items']));
    }

    private function checks(): BundledTable
    {
        $ledger = $this->answer['reconciliation'];
        $rows = [];

        foreach ($ledger['findings'] as $finding) {
            $clean = $finding['status'] === 'clean';

            $rows[] = [
                'check' => $this->text($finding, 'label'),
                'result' => $clean ? $this->say('Agrees', 'متطابق') : $this->say('Found something', 'وجد ما يستدعي النظر'),
                'examined' => $finding['examined'],
                'affected' => $finding['affected'],
                'amount' => $this->money($finding['amount'], $finding['currency']),
                'currency' => $finding['currency'],
                'explanation' => $finding['explanation']['explanation'] ?? null,
                'explained_by' => $finding['explanation']['explained_by'] ?? null,
            ];
        }

        foreach ($ledger['not_checked'] as $row) {
            $rows[] = [
                'check' => $this->text($row, 'label'),
                'result' => ($row['nothing_to_check'] ?? false)
                    ? $this->say('Nothing of the kind in the period', 'لا شيء من هذا النوع في الفترة')
                    : $this->say('Not checked', 'لم يُفحص'),
                'explanation' => $this->text($row, 'reason'),
            ];
        }

        return new BundledTable(
            'ledger-checks',
            $this->say('Ledger checks', 'فحوص دفتر الأستاذ'),
            $this->columns([
                'check' => ['Check', 'الفحص', 'text'],
                'result' => ['Result', 'النتيجة', 'text'],
                'examined' => ['Looked at', 'ما فُحص', ValueType::COUNT],
                'affected' => ['Need a look', 'ما يستدعي النظر', ValueType::COUNT],
                'amount' => ['Amount', 'المبلغ', ValueType::MONEY],
                'currency' => ['Currency', 'العملة', 'text'],
                'explanation' => ['Explanation', 'التفسير', 'text'],
                'explained_by' => ['Explained by', 'فسَّره', 'text'],
            ]),
            $rows,
            // What stopped the checks from saying more is part of what they said.
            array_values(array_filter(array_map(
                fn (array $gap): string => $this->text($gap, 'reason'),
                $ledger['gaps'] ?? [],
            ))),
        );
    }

    private function missingData(): BundledTable
    {
        $standing = [
            'open' => $this->say('Waiting', 'بانتظار الرد'),
            'answered' => $this->say('Answered', 'تم الرد'),
            'withdrawn' => $this->say('Withdrawn', 'سُحب'),
        ];

        return new BundledTable('data-asked-for', $this->say('Data asked for', 'البيانات المطلوبة'), $this->columns([
            'subject' => ['What was missing', 'ما كان ناقصاً', 'text'],
            'affects' => ['What it affects', 'ما يتأثر به', 'text'],
            'asked' => ['Asked of', 'طُلب من', 'text'],
            'due' => ['Due', 'الموعد', 'date'],
            'status' => ['Status', 'الحالة', 'text'],
            'answer' => ['Answer', 'الرد', 'text'],
            'by' => ['Answered by', 'أجاب عنه', 'text'],
        ]), array_map(fn (array $row): array => [
            'subject' => $this->text($row, 'subject'),
            'affects' => $this->text($row, 'affects'),
            // Figures stored before a colleague could be asked say only the first of the two.
            'asked' => $row['asked_of'] ?? $row['requested_from'],
            'due' => $row['due_on'],
            'status' => $standing[$row['status']] ?? $row['status'],
            'answer' => $row['answer'],
            'by' => $row['answered_by'],
        ], $this->answer['missing_data']), $this->whenEmpty(
            $this->answer['missing_data'],
            'Nothing was recorded as missing. That is what people entered here, not a check that everything arrived.',
            'لم يُسجَّل شيء على أنه ناقص. هذا ما أدخله الأشخاص هنا، وليس فحصاً يثبت أن كل شيء وصل.',
        ));
    }

    /** What the period was closed without: why, until when, and the two who accepted it. */
    private function acceptedAsMissing(): BundledTable
    {
        return new BundledTable('accepted-as-missing', $this->say('Accepted as missing', 'ما قُبل نقصه'), $this->columns([
            'what' => ['What is missing', 'ما ينقص', 'text'],
            'because' => ['Why it was closed without it', 'سبب الإقفال من دونه', 'text'],
            'until' => ['Accepted until', 'مقبول حتى', 'date'],
            'asked_by' => ['Asked by', 'طلبه', 'text'],
            'accepted_by' => ['Accepted by', 'قبله', 'text'],
            'at' => ['When', 'متى', 'text'],
        ]), array_map(fn (array $row): array => [
            'what' => $this->text($row, 'missing'),
            'because' => $row['because'],
            'until' => $row['until'],
            'asked_by' => $row['asked_by'],
            'accepted_by' => implode($this->say(', ', '، '), array_column($row['accepted_by'], 'name')),
            'at' => self::moment($row['accepted_at']),
        ], $this->answer['accepted_as_missing']));
    }

    /** A statement as its own report prints it, from the figures that were kept. */
    private function statement(string $kind): BundledTable
    {
        $definition = ReportCatalogue::get($kind);
        $kept = $this->answer['statements'][$kind];
        $currency = (string) ($kept['currency'] ?? '');
        $ids = array_map(static fn (ReportColumn $column): string => $column->id, $definition->columns);
        $columns = [];

        foreach ($definition->columns as $column) {
            $columns[$column->id] = [$this->arabic ? $column->labelAr : $column->label, $column->type];
        }

        return new BundledTable(
            str_replace('_', '-', $kind),
            $this->arabic ? $definition->labelAr : $definition->label,
            $columns,
            array_map(fn (array $row): array => array_combine(
                $ids,
                ReportFile::line($this->executor->cells($row, $definition->columns, $currency), $definition->columns, $this->arabic),
            ), $kept['drawn'] ? $kept['rows'] : []),
            $kept['drawn'] ? [] : [$this->text($kept, 'reason')],
            ArtifactClass::ACCOUNTING_STATEMENT,
        );
    }

    private function bankAndCash(): BundledTable
    {
        $answer = $this->answer['bank_and_cash'];
        $figures = ['opening', 'money_in', 'money_out', 'recorded_balance', 'not_matched_yet'];

        return new BundledTable(
            'bank-and-cash',
            $this->say('Bank and cash', 'البنوك والنقد'),
            $this->columns([
                'journal' => ['Journal', 'اليومية', 'text'],
                'code' => ['Code', 'الرمز', 'text'],
                'opening' => ['Before the period', 'قبل الفترة', ValueType::MONEY],
                'money_in' => ['Money in', 'المقبوض', ValueType::MONEY],
                'money_out' => ['Money out', 'المدفوع', ValueType::MONEY],
                'recorded_balance' => ['Balance in the ledger', 'الرصيد في دفتر الأستاذ', ValueType::MONEY],
                'not_matched_yet' => ['Not matched yet', 'لم يُطابَق بعد', ValueType::MONEY],
                'currency' => ['Currency', 'العملة', 'text'],
            ]),
            array_map(fn (array $row): array => [
                'journal' => $this->text($row, 'name'),
                'code' => $row['code'],
                'currency' => $answer['currency'],
                ...array_combine($figures, array_map(fn (string $figure): string => $this->figure($row[$figure]), $figures)),
            ], $answer['journals'] ?? []),
            array_values(array_filter([
                $this->text($answer, 'reason'),
                $answer['what_this_is'][$this->arabic ? 'ar' : 'en'] ?? '',
            ])),
        );
    }

    /** What the bank's own statements say each account held, beside what the books say it held. */
    private function bankStatements(): BundledTable
    {
        $statements = $this->answer['bank_and_cash']['statements'];
        $figures = ['bank', 'books', 'difference'];

        return new BundledTable(
            'bank-statements',
            $this->say('The bank statement beside the books', 'كشف البنك إلى جانب الدفاتر'),
            $this->columns([
                'journal' => ['Account', 'الحساب', 'text'],
                'code' => ['Code', 'الرمز', 'text'],
                'on_date' => ['At the end of', 'في نهاية يوم', 'date'],
                'bank' => ['According to the bank', 'بحسب كشف البنك', ValueType::MONEY],
                'books' => ['In the books', 'في الدفاتر', ValueType::MONEY],
                'difference' => ['Difference', 'الفرق', ValueType::MONEY],
                'currency' => ['Currency', 'العملة', 'text'],
                'note' => ['Note', 'ملاحظة', 'text'],
            ]),
            array_map(fn (array $row): array => [
                'journal' => $this->text($row, 'name'),
                'code' => $row['code'],
                'on_date' => $row['on_date'],
                'currency' => $row['books']['currency'] ?? $row['bank']['currency'] ?? null,
                'note' => $this->remark($row['bank']) ?? $this->remark($row['books']),
                ...array_combine($figures, array_map(fn (string $figure): string => $this->figure($row[$figure]), $figures)),
            ], $statements['rows']),
            array_values(array_filter([
                $this->text($statements, 'reason'),
                ...($statements['state'] === 'ok' ? $this->whenEmpty($statements['rows'], 'The books hold no bank or cash account.', 'لا يوجد في الدفاتر حساب بنكي أو صندوق نقد.') : []),
            ])),
        );
    }

    private function tax(): BundledTable
    {
        $tax = $this->answer['tax'];
        $rows = [];

        foreach ([
            'charged' => ['Tax charged on sales', 'الضريبة المحمَّلة على المبيعات'],
            'collected' => ['Of which already collected', 'منها ما حُصِّل'],
            'recoverable' => ['Tax charged by suppliers', 'الضريبة التي حمَّلها الموردون'],
            'paid' => ['Paid over in the period', 'المسدَّد خلال الفترة'],
            'outstanding' => ['Still on the tax accounts', 'الباقي على حسابات الضريبة'],
        ] as $key => [$label, $labelAr]) {
            $rows[] = $this->taxLine('Recorded in the books', 'مسجَّل في الدفاتر', $label, $labelAr, $tax['recorded'][$key] ?? null, $tax['currency']);
        }

        $rows[] = $this->taxLine('Worked out from the rules', 'محتسَب من القواعد', 'Tax on sales', 'الضريبة على المبيعات', $tax['modelled']['output_tax'] ?? null, $tax['currency']);
        $rows[] = $this->taxLine('Between the two', 'بين الاثنين', 'Tax on sales', 'الضريبة على المبيعات', $tax['difference']['output_tax'] ?? null, $tax['currency']);

        return new BundledTable('tax', $this->say('Tax: recorded and worked out', 'الضريبة: المسجَّل والمحتسَب'), $this->columns([
            'side' => ['Which', 'أيهما', 'text'],
            'figure' => ['Figure', 'الرقم', 'text'],
            'amount' => ['Amount', 'المبلغ', ValueType::MONEY],
            'currency' => ['Currency', 'العملة', 'text'],
            'note' => ['Note', 'ملاحظة', 'text'],
        ]), $rows, [$this->arabic ? $tax['what_this_is']['ar'] : $tax['what_this_is']['en']]);
    }

    /**
     * @param  array<string, mixed>|null  $figure
     * @return array<string, ?string>
     */
    private function taxLine(string $side, string $sideAr, string $label, string $labelAr, ?array $figure, ?string $currency): array
    {
        return [
            'side' => $this->say($side, $sideAr),
            'figure' => $this->say($label, $labelAr),
            'amount' => $figure === null ? '' : $this->figure($figure),
            'currency' => $figure['currency'] ?? $currency,
            'note' => $figure === null ? null : $this->remark($figure),
        ];
    }

    private function workingPaper(): BundledTable
    {
        $paper = $this->answer['tax_working_paper'];
        $directions = [
            'collected' => $this->say('On sales', 'على المبيعات'),
            'paid' => $this->say('On purchases', 'على المشتريات'),
        ];
        $rows = [];

        foreach ($paper['lines'] as $line) {
            $rows[] = [
                'side' => $directions[$line['direction']],
                'tax' => $line['tax'],
                'rate' => StatusLabels::label(StatusLabels::TAX_RATE, $line['recorded_rate'], $this->arabic),
                'base' => $this->figure($line['base']),
                'amount' => $this->figure($line['amount']),
                'currency' => $paper['currency'],
                'document_currency' => $line['document_currency'],
                'in_document_currency' => $this->figure($line['in_document_currency']),
                'exchange_rate' => $line['exchange_rate'],
                'at_that_rate' => $line['at_that_rate'] === null ? '' : $this->figure($line['at_that_rate']),
                'entries' => $line['postings'],
                'note' => $line['at_that_rate'] === null ? null : $this->remark($line['at_that_rate']),
            ];
        }

        foreach ([
            ['Total on sales', 'الإجمالي على المبيعات', 'taxable_base_collected', 'tax_collected'],
            ['Total on purchases', 'الإجمالي على المشتريات', 'taxable_base_paid', 'tax_paid'],
            ['Sales less purchases', 'المبيعات ناقص المشتريات', null, 'tax_net'],
        ] as [$label, $labelAr, $base, $amount]) {
            $rows[] = [
                'side' => $this->say($label, $labelAr),
                'base' => $base === null ? '' : $this->figure($paper['totals'][$base]),
                'amount' => $this->figure($paper['totals'][$amount]),
                'currency' => $paper['currency'],
                'note' => $this->remark($paper['totals'][$amount]),
            ];
        }

        return new BundledTable(
            'tax-working-paper',
            $this->say('Tax working paper', 'ورقة العمل الضريبية'),
            $this->columns([
                'side' => ['Side', 'الجهة', 'text'],
                'tax' => ['Tax', 'الضريبة', 'text'],
                'rate' => ['Recorded rate', 'النسبة المسجَّلة', 'text'],
                'base' => ['Base', 'الوعاء', ValueType::MONEY],
                'amount' => ['Tax amount', 'مبلغ الضريبة', ValueType::MONEY],
                'currency' => ['Books currency', 'عملة الدفاتر', 'text'],
                'document_currency' => ['Document currency', 'عملة المستند', 'text'],
                'in_document_currency' => ['Tax on the documents', 'الضريبة على المستندات', ValueType::MONEY],
                'exchange_rate' => ['Exchange rate', 'سعر الصرف', ValueType::DECIMAL],
                'at_that_rate' => ['Tax at that rate', 'الضريبة بذلك السعر', ValueType::MONEY],
                'entries' => ['Entries', 'القيود', ValueType::COUNT],
                'note' => ['Note', 'ملاحظة', 'text'],
            ]),
            $rows,
            [match ($paper['lines_agree_with_totals']) {
                true => $this->say('The totals were asked for on their own, and the lines add up to them.', 'طُلبت الإجماليات مستقلةً، ومجموع السطور يساويها.'),
                false => $this->say('The totals were asked for on their own, and the lines do not add up to them.', 'طُلبت الإجماليات مستقلةً، ومجموع السطور لا يساويها.'),
                default => $this->say('The totals could not be worked out, so the lines could not be compared with them.', 'تعذّر احتساب الإجماليات، فلم يمكن مقارنة السطور بها.'),
            }],
        );
    }

    /** The version of every rule whose rate was used, and the pack it was published in. */
    private function rules(): BundledTable
    {
        $rates = array_column($this->answer['tax']['basis']['rates_in_force'], 'rate', 'rule_version_id');
        $rows = [];

        foreach ($this->answer['rules'] as $pack) {
            foreach ($pack['rules'] as $rule) {
                $rows[] = [
                    'pack' => $this->text($pack, 'title'),
                    'version' => $pack['version'],
                    'rule' => $this->text($rule, 'title'),
                    'rule_version' => $rule['rule_version_id'],
                    'rate' => $rates[$rule['rule_version_id']] ?? null,
                    'from' => $rule['effective_from'],
                    'to' => $rule['effective_to'],
                ];
            }
        }

        return new BundledTable(
            'rules-in-force',
            $this->say('Rules in force', 'القواعد السارية'),
            $this->columns([
                'pack' => ['Rule pack', 'حزمة القواعد', 'text'],
                'version' => ['Version', 'الإصدار', 'text'],
                'rule' => ['Rule', 'القاعدة', 'text'],
                'rule_version' => ['Rule version', 'إصدار القاعدة', ValueType::COUNT],
                'rate' => ['Rate %', 'النسبة %', ValueType::DECIMAL],
                'from' => ['In force from', 'سارية من', 'date'],
                'to' => ['Until', 'حتى', 'date'],
            ]),
            $rows,
            $rows === [] ? [$this->say(
                'No approved rule covers this period, so nothing was worked out from one.',
                'لا توجد قاعدة معتمدة تغطي هذه الفترة، فلم يُحتسب شيء استناداً إلى قاعدة.',
            )] : [],
        );
    }

    /** How the worked-out tax was reached: each kind of sale, and the rate that applied or why none did. */
    private function traces(): BundledTable
    {
        $shapes = $this->answer['tax']['basis']['shapes'] ?? [];
        $notSaid = CommercialBasis::remarks((int) array_sum(array_column($shapes, 'lines')), (int) array_sum(array_column($shapes, 'kind_not_said')));

        return new BundledTable('how-the-tax-was-worked-out', $this->say('How the tax was worked out', 'كيف احتُسبت الضريبة'), $this->columns([
            'sales' => ['Kind of sale', 'نوع البيع', 'text'],
            'lines' => ['Lines', 'السطور', ValueType::COUNT],
            'kind_not_said' => ['Of them of no known kind', 'منها ما لم يُعرف نوعه', ValueType::COUNT],
            'base' => ['Sales', 'المبيعات', ValueType::MONEY],
            'currency' => ['Currency', 'العملة', 'text'],
            'rate' => ['Rate %', 'النسبة %', ValueType::DECIMAL],
            'rule_version' => ['Rule version', 'إصدار القاعدة', ValueType::COUNT],
            'why' => ['Why no rate', 'سبب غياب النسبة', 'text'],
        ]), array_map(fn (array $shape): array => [
            'sales' => SaleAttribute::describe((array) $shape['attributes'], $this->arabic),
            'lines' => $shape['lines'],
            'kind_not_said' => $shape['kind_not_said'] ?? null,
            'base' => $this->figure($shape['base']),
            'currency' => $shape['base']['currency'] ?? null,
            'rate' => $shape['rate'],
            'rule_version' => $shape['rule_version_id'],
            'why' => $this->text($shape, 'reason') ?: $this->relief($shape['relief'] ?? null),
        ], $shapes), [...array_map(fn (array $said): string => $this->say($said['en'], $said['ar']), $notSaid), ...$this->whenEmpty(
            $shapes,
            'No tax was worked out from a rule for this period, so there is no working to show.',
            'لم تُحتسب ضريبة من قاعدة لهذه الفترة، فلا يوجد احتساب يُعرض.',
        )]);
    }

    /**
     * "Exempt: exported goods". A sale a relief takes the tax off has no rate, and that is its answer.
     *
     * @param  array<string, mixed>|null  $relief
     */
    private function relief(?array $relief): string
    {
        if ($relief === null) {
            return '';
        }

        $called = TaxRelief::called($relief['treatment'] ?? null);
        $title = $this->text($relief, 'title');

        return $called === null ? $title : $this->say($called['en'], $called['ar']).': '.$title;
    }

    /** What each declared figure means and how it is measured, in the words the platform gives it. */
    private function measures(): BundledTable
    {
        return new BundledTable(
            'how-each-figure-is-measured',
            $this->say('How each figure is measured', 'كيف يُقاس كل رقم'),
            $this->columns([
                'figure' => ['Figure', 'الرقم', 'text'],
                'id' => ['Reference', 'المرجع', 'text'],
                'measured' => ['How it is measured', 'كيف يُقاس', 'text'],
            ]),
            array_map(function (string $id): array {
                // A figure of the ledger is defined where the dashboard defines it. The analytical
                // metric of the same name measures orders.
                $ledger = KpiDefinitions::all()[$id] ?? null;
                $metric = $ledger === null ? MetricRegistry::get($id) : null;

                return [
                    'figure' => $ledger === null ? $this->say($metric->label, $metric->labelAr) : $this->text($ledger, 'name'),
                    'id' => $id,
                    'measured' => $ledger === null
                        ? $this->say($metric->description, $metric->descriptionAr)
                        : $this->text($ledger, 'formula').' '.$this->text($ledger, 'source'),
                ];
            }, $this->snapshot->metric_ids),
            [$this->say(
                'Definitions as of version '.$this->snapshot->engine_version.'.',
                'التعريفات وفق الإصدار '.$this->snapshot->engine_version.'.',
            )],
        );
    }

    /**
     * What supports the close, by name and hash. The documents themselves stay where they are.
     *
     * A document filed under a step that takes a grant the package does not is named by its hash only.
     */
    private function documents(): BundledTable
    {
        return new BundledTable('documents', $this->say('Supporting documents', 'المستندات المؤيدة'), $this->columns([
            'name' => ['Document', 'المستند', 'text'],
            'step' => ['Supports', 'يؤيد', 'text'],
            'bytes' => ['Size in bytes', 'الحجم بالبايت', ValueType::COUNT],
            'sha256' => ['SHA-256', 'SHA-256', 'text'],
        ]), array_map(function (array $row): array {
            $step = $row['item_key'] === null ? null : ChecklistRegistry::get($row['item_key']);

            return [
                'name' => $step !== null && ! ReportPackages::takes(ReportPackages::AUDIT, $step->responsibility)
                    ? $this->say('Name withheld', 'الاسم محجوب')
                    : $row['name'],
                'step' => match (true) {
                    ($row['set_aside'] ?? false) => $this->say('Nothing: a malware scan set it aside, so nobody has read it', 'لا شيء: عُزل بعد فحص البرمجيات الخبيثة ولم يقرأه أحد'),
                    $step === null => $this->say('The period as a whole', 'الفترة كلها'),
                    default => $this->say($step->label, $step->labelAr),
                },
                'bytes' => $row['bytes'],
                'sha256' => $row['sha256'],
            ];
        }, $this->answer['documents']), $this->whenEmpty(
            $this->answer['documents'],
            'No document is attached to this close.',
            'لا مستند مرفق بهذا الإقفال.',
        ));
    }

    /** @param list<array<string, mixed>> $chain */
    private function signatures(array $chain): BundledTable
    {
        $outcomes = [
            Approval::PENDING => $this->say('Waiting', 'بانتظار القرار'),
            Approval::APPROVED => $this->say('Given', 'مُنح'),
            Approval::REJECTED => $this->say('Refused', 'رُفض'),
            Approval::WITHDRAWN => $this->say('Withdrawn', 'سُحب'),
            Approval::SUPERSEDED => $this->say('Replaced by a later request', 'حلّ محله طلب لاحق'),
        ];

        return new BundledTable('reviews-and-approvals', $this->say('Reviews and approvals', 'المراجعات والاعتمادات'), $this->columns([
            'stage' => ['Stage', 'المرحلة', 'text'],
            'asked_by' => ['Asked by', 'طلبه', 'text'],
            'asked_at' => ['Asked', 'وقت الطلب', 'text'],
            'outcome' => ['Decision', 'القرار', 'text'],
            'by' => ['Decided by', 'قرّره', 'text'],
            'at' => ['Decided', 'وقت القرار', 'text'],
            'qualification' => ['Acting as', 'بصفته', 'text'],
            'note' => ['Note', 'ملاحظة', 'text'],
            'figures' => ['On the stored figures', 'على الأرقام المحفوظة', 'text'],
        ]), array_map(fn (array $row): array => [
            'stage' => $this->text($row, 'label'),
            'asked_by' => $row['requested_by'],
            'asked_at' => self::moment($row['requested_at']),
            // It stays in the record as it was given, and what became of it stands beside it.
            'outcome' => $row['taken_back'] === null ? $outcomes[$row['status']] ?? $row['status'] : $this->say(
                'Given, then taken back by '.$row['taken_back']['by'],
                'مُنح ثم سحبه '.$row['taken_back']['by'],
            ),
            'by' => $row['decided_by'],
            'at' => self::moment($row['decided_at']),
            'qualification' => $row['qualification'],
            'note' => $row['taken_back']['why'] ?? $row['note'],
            'figures' => $row['figures_digest'],
        ], $chain), $this->whenEmpty(
            $chain,
            'Nobody has reviewed or approved this period.',
            'لم يراجع أحد هذه الفترة ولم يعتمدها.',
        ));
    }

    /** Every record the figures rest on, by model and id. Read by a program, not by a person. */
    private function references(): BundledTable
    {
        $references = (array) $this->snapshot->record_references;
        $own = $this->snapshot->book()->isOwn();

        return new BundledTable(
            'record-references',
            $own ? $this->say('Entries behind the figures', 'القيود خلف الأرقام') : $this->say('Odoo records behind the figures', 'سجلات أودو خلف الأرقام'),
            $this->columns([
                'model' => $own ? ['Kept as', 'محفوظ بصفة', 'text'] : ['Odoo model', 'نموذج أودو', 'text'],
                'id' => ['Record', 'السجل', ValueType::COUNT],
            ]),
            (static function () use ($references): Generator {
                foreach ($references as $model => $ids) {
                    foreach ($ids as $id) {
                        yield ['model' => (string) $model, 'id' => (int) $id];
                    }
                }
            })(),
            appendix: true,
        );
    }

    /**
     * @param  array<string, list<array<string, mixed>>>|null  $governance
     * @return list<BundledTable>
     */
    private function governance(?array $governance): array
    {
        $unknown = $governance === null ? [$this->say(
            'No legal entity is confirmed for these books, so nothing about one can be stated here.',
            'لا كيان قانوني مؤكَّد لهذه الدفاتر، فلا يمكن بيان شيء عنه هنا.',
        )] : [];
        $unconfirmed = $this->say('Not confirmed', 'غير مؤكَّد');

        return [
            new BundledTable('the-entity', $this->say('The entity', 'الكيان'), $this->columns([
                'label' => ['Detail', 'البيان', 'text'],
                'value' => ['On record', 'المسجَّل', 'text'],
            ]), array_map(fn (array $row): array => [
                'label' => $this->text($row, 'label'),
                'value' => $this->text($row, 'value'),
            ], $governance['identity'] ?? []), $unknown),
            new BundledTable('governance', $this->say('People and capital', 'الأشخاص ورأس المال'), $this->columns([
                'label' => ['Detail', 'البيان', 'text'],
                'value' => ['On record', 'المسجَّل', 'text'],
                'detail' => ['More', 'تفاصيل', 'text'],
                'since' => ['Since', 'منذ', 'date'],
                'until' => ['Until', 'حتى', 'date'],
                'confirmed' => ['Confirmed on', 'تاريخ التأكيد', 'text'],
            ]), array_map(fn (array $row): array => [
                'label' => $this->text($row, 'label'),
                'value' => $row['value'],
                'detail' => $this->text($row, 'detail'),
                'since' => $row['since'],
                'until' => $row['until'],
                'confirmed' => $row['confirmed_on'] ?? $unconfirmed,
            ], $governance['facts'] ?? []), $unknown),
            new BundledTable('registrations', $this->say('Registrations', 'التسجيلات'), $this->columns([
                'kind' => ['Kind', 'النوع', 'text'],
                'authority' => ['Authority', 'الجهة', 'text'],
                'number' => ['Number', 'الرقم', 'text'],
                'status' => ['Status', 'الحالة', 'text'],
                'since' => ['Since', 'منذ', 'date'],
            ]), array_map(fn (array $row): array => [
                ...$row,
                'authority' => $this->text($row, 'authority'),
            ], $governance['registrations'] ?? []), $unknown),
            new BundledTable('decisions', $this->say('Decisions recorded in the year', 'القرارات المسجَّلة في السنة'), $this->columns([
                'decided_on' => ['Decided on', 'تاريخ القرار', 'date'],
                'title' => ['Decision', 'القرار', 'text'],
                'minute_reference' => ['Minutes', 'المحضر', 'text'],
            ]), array_map(fn (array $row): array => [
                ...$row,
                'title' => $this->text($row, 'title'),
            ], $governance['acts'] ?? []), $unknown),
        ];
    }

    // ── Saying things ─────────────────────────────────────────────────────────────────

    private function say(string $en, string $ar): string
    {
        return $this->arabic ? $ar : $en;
    }

    /** @param array<string, mixed> $row */
    private function text(array $row, string $key): string
    {
        return (string) (($this->arabic ? ($row[$key.'_ar'] ?? null) : null) ?? $row[$key] ?? '');
    }

    /**
     * An empty table reads as reassurance unless it says what its emptiness means.
     *
     * @param  array<int|string, mixed>  $rows
     * @return list<string>
     */
    private function whenEmpty(array $rows, string $en, string $ar): array
    {
        return $rows === [] ? [$this->say($en, $ar)] : [];
    }

    private function yes(bool $value): string
    {
        return $value ? $this->say('Yes', 'نعم') : $this->say('No', 'لا');
    }

    /** @param array<string, mixed> $metric */
    private function figure(array $metric): string
    {
        // An estimate and a figure both have a value. One that has none is explained beside it.
        return ($metric['value'] ?? null) === null ? '' : (string) $metric['value'];
    }

    /** @param array<string, mixed> $metric why there is no figure, or on what basis it was estimated */
    private function remark(array $metric): ?string
    {
        return match ($metric['state'] ?? null) {
            Metric::UNAVAILABLE => $this->text($metric, 'detail'),
            Metric::ESTIMATED => $this->text($metric, 'basis'),
            default => null,
        };
    }

    private function money(string|int|null $amount, ?string $currency): string
    {
        return match (true) {
            $amount === null => '',
            $currency === null => (string) $amount,
            default => Money::of((string) $amount, $currency)->toResponseString(),
        };
    }

    private static function moment(?string $at): ?string
    {
        return $at === null
            ? null
            : CarbonImmutable::parse($at)->timezone((string) config('premier.business_timezone', 'Asia/Kuwait'))->format('Y-m-d H:i');
    }

    /**
     * @param  array<string, array{0: string, 1: string, 2: string}>  $declared
     * @return array<string, array{0: string, 1: string}>
     */
    private function columns(array $declared): array
    {
        return array_map(fn (array $column): array => [$this->arabic ? $column[1] : $column[0], $column[2]], $declared);
    }
}
