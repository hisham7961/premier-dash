<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\LedgerCheck;

/**
 * "Do the books hold together?" — answered by queries, not by a second opinion.
 *
 * The brief is explicit about the failure this avoids: *"A second LLM agreeing with an answer
 * is not financial verification."* So the model does not audit anything. It calls this, gets
 * a verdict that is the same every time for the same data, and writes it as sentences. It
 * cannot add a finding, soften one, or change a count: there is no argument that lets it, and
 * every number it might repeat is already a measurement, so a figure it invents is flagged by
 * the answer's own figure check.
 *
 * What comes back is a table of checks, which the clients draw by type — so the reader sees
 * the verdict the application computed next to whatever the model wrote about it, and can tell
 * the two apart.
 *
 * Two deliberate absences. There is no `company` argument: the scope is the reader's resolved
 * company access and nothing else can widen it. And no customer or supplier is ever named in
 * the evidence — a finding points at a document reference, a date and an amount, which is what
 * a reader needs to go and look, and is why this tool's ceiling is internal rather than
 * confidential.
 */
final class AuditTool implements AiTool, OpensMore
{
    public function __construct(private readonly BooksAudit $audit) {}

    public function key(): string
    {
        return 'financial_audit';
    }

    public function purpose(): string
    {
        return 'Runs the application\'s deterministic financial checks over a period: that posted '
            .'journal entries balance, that settlement flags agree with remaining balances, that '
            .'each invoice\'s tax matches its own tax lines, that the tax settings agree with what '
            .'Odoo recorded, that an exchange rate governs every foreign-currency posting day, '
            .'which documents are dated ahead of today, how much is still in draft and so '
            .'excluded from every figure, numbering, duplicates and credit notes, payments and '
            .'orders against invoices, the ledger against the documents, and movements with owners, '
            .'lenders and related parties. The application decides what is wrong; report what it '
            .'returns and do not add findings, judgements or causes of your own. A check that '
            .'could not run is listed separately and is not a clean result — say so rather than '
            .'implying everything was checked.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'range' => [
                    'type' => 'string',
                    'description' => 'A named period such as last_30_days, this_month, '
                        .'previous_month, this_quarter, this_year.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Document references, dates and amounts; no counterparty is named. A finding points
        // at the ledger, not at a person, and the evidence is built here rather than by a
        // check, so that stays true as checks are added.
        return Classification::INTERNAL;
    }

    public function permission(): ?string
    {
        // The audit itself needs no more than the dashboard; each check carries its own
        // requirement and `BooksAudit` enforces those, naming what it withheld.
        return Permissions::DASHBOARD_VIEW;
    }

    /** Every check reads its own part of the books, and one the reader may not read is named as left out. */
    public function opens(array $arguments): array
    {
        return array_values(array_unique(array_merge(...array_values(array_map(
            static fn (LedgerCheck $check): array => array_merge(...array_map(Permissions::figuresNeed(...), BooksAudit::needs($check))),
            $this->audit->checks(),
        )))));
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $preset = Argument::text($arguments, 'range') ?? 'last_30_days';

        if (! in_array($preset, DateRange::presets(), true)) {
            throw ToolRefused::badArguments('Unknown period: '.$preset.'.');
        }

        /*
         * The request's own scope, not a fresh resolution.
         *
         * `resolve($user)` with no ids sets the scope to every company the reader may see, and
         * because the binding is `scoped`, it does that to the shared instance — so the widening
         * outlives this tool call and the rest of the request runs against it. §41 says every
         * answer must use the selected authorised scope and §58 forbids bypassing scope through
         * AI; `AiChatController::scope()` carries the whole argument in its docblock, where it
         * records this defect as fixed on the controller. It was fixed there and in the other
         * nine tools, which all read the context as it stands. This one was the exception.
         */
        $companies = app(CompanyContext::class);

        $report = $this->audit->run(
            new AuditScope($companies->ids(), DateRange::preset($preset)),
            $context->user,
        );

        $arabic = $context->isArabic();

        return new ToolResult(
            data: [
                'period' => $report['period'],
                'clean' => $report['clean'],
                'checks_run' => $report['checks_run'],
                'columns' => $this->columns(),
                'rows' => $this->rows($report['findings'], $arabic),
                'findings' => $this->detail($report['findings'], $arabic),
                'could_not_check' => array_map(static fn (array $item): array => [
                    'check' => $item['check'],
                    'title' => $arabic ? $item['title_ar'] : $item['title'],
                    'why' => $arabic ? $item['reason_ar'] : $item['reason'],
                ], $report['not_checked']),
                'not_permitted_for_this_reader' => $report['withheld'],
            ],
            classification: Classification::INTERNAL,
            note: $report['not_checked'] === [] && $report['withheld'] === [] ? null : [
                'en' => 'Not every check ran.',
                'ar' => 'لم تُجرَ كل الفحوص.',
            ],
            direction: $report['not_checked'] === [] && $report['withheld'] === []
                ? null
                : 'Name the checks that did not run. A verdict drawn from the rest is not a '
                    .'verdict on the books.',
        );
    }

    /**
     * The table a client draws.
     *
     * Shaped the way the analytics engine shapes a grouped result — a dimension and measured
     * columns — so the existing table block renders it on both clients with nothing new to
     * build, and so the counts travel as measurements rather than as prose.
     *
     * @return list<array<string, mixed>>
     */
    private function columns(): array
    {
        return [
            ['key' => 'check', 'label' => 'Check', 'label_ar' => 'الفحص', 'kind' => 'dimension'],
            ['key' => 'outcome', 'label' => 'Outcome', 'label_ar' => 'النتيجة', 'kind' => 'dimension'],
            ['key' => 'affected', 'label' => 'Records', 'label_ar' => 'السجلات', 'kind' => 'metric'],
            ['key' => 'examined', 'label' => 'Examined', 'label_ar' => 'المفحوصة', 'kind' => 'metric'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $findings
     * @return list<array<string, mixed>>
     */
    private function rows(array $findings, bool $arabic): array
    {
        $rows = [];

        foreach ($findings as $finding) {
            $clean = $finding['status'] !== 'found';

            $rows[] = [
                'group' => [
                    'check' => (string) ($arabic ? $finding['title_ar'] : $finding['title']),
                    'outcome' => $clean
                        ? ($arabic ? 'لم يوجد شيء' : 'nothing found')
                        : ($arabic ? 'يحتاج مراجعة' : 'needs review'),
                ],
                'metrics' => [
                    'affected' => ['value' => (string) $finding['affected'], 'state' => 'ok'],
                    'examined' => ['value' => (string) $finding['examined'], 'state' => 'ok'],
                ],
            ];
        }

        return $rows;
    }

    /**
     * The detail a model reads, in one language.
     *
     * The method sentence travels with the finding on purpose: a reader who disagrees should
     * be able to disagree with the rule, not only with the number, and a model asked "why do
     * you say that" has the rule in front of it rather than having to invent one. A check that
     * found nothing is a row in the table above and is only here for what it could not judge.
     *
     * @param  list<array<string, mixed>>  $findings
     * @return list<array<string, mixed>>
     */
    private function detail(array $findings, bool $arabic): array
    {
        $detail = [];

        foreach ($findings as $finding) {
            $open = array_map(static fn (array $note): array => [
                'records' => $note['count'],
                'why' => $arabic ? $note['ar'] : $note['en'],
            ], $finding['unjudged']);

            if ($finding['status'] !== CheckResult::FOUND) {
                if ($open !== []) {
                    $detail[] = [
                        'check' => $finding['check'],
                        'title' => $arabic ? $finding['title_ar'] : $finding['title'],
                        'status' => $finding['status'],
                        'examined' => $finding['examined'],
                        'could_not_judge' => $open,
                    ];
                }

                continue;
            }

            $aboutPeople = $this->audit->check($finding['check'])?->permission() === Permissions::LEGAL_VIEW_SENSITIVE_PARTIES;

            $detail[] = [
                'check' => $finding['check'],
                'title' => $arabic ? $finding['title_ar'] : $finding['title'],
                'method' => $arabic ? $finding['method_ar'] : $finding['method'],
                'status' => $finding['status'],
                'severity' => $finding['severity'],
                'examined' => $finding['examined'],
                'affected' => $finding['affected'],
                'amount' => $aboutPeople ? null : $finding['amount'],
                'currency' => $aboutPeople ? null : $finding['currency'],
                'confidence' => $finding['confidence'],
                'affected_periods' => $finding['affected_periods'],
                'what_to_do' => $arabic ? $finding['remediation_ar'] : $finding['remediation'],
                // What passed between a company and its owners is counted here and read there.
                'examples' => $aboutPeople ? [] : array_map(static fn (array $row): array => self::example($row, $arabic), $finding['evidence']),
                'examples_are_in_the_audit_page_only' => $aboutPeople,
                'more_exist' => $finding['evidence_capped'],
                'could_not_judge' => $open,
            ];
        }

        return $detail;
    }

    /**
     * One record, as far as the model needs it: a reference, a date, the amounts and the sentence.
     *
     * The identifiers a later run recognises the record by stay behind. They mean nothing to a
     * reader, and a model that saw one would eventually quote it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function example(array $row, bool $arabic): array
    {
        $values = [];

        foreach ($row['values'] ?? [] as $value) {
            // A value that asks for a permission of its own was opened for this reader, not for a model.
            if ($value['restricted'] ?? false) {
                continue;
            }

            $said = $arabic ? ($value['value_ar'] ?? $value['value']) : $value['value'];
            $values[(string) ($arabic ? $value['label_ar'] : $value['label'])] = trim($said.' '.($value['currency'] ?? ''));
        }

        return array_filter([
            'kind' => $row['kind'],
            'reference' => $row['reference'],
            'date' => $row['date'] ?? null,
            'amount' => $row['amount'] ?? null,
            'currency' => $row['currency'] ?? null,
            'what' => $arabic ? ($row['note_ar'] ?? null) : ($row['note'] ?? null),
            'recorded' => $values === [] ? null : $values,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
