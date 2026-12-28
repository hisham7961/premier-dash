<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\Scenario;
use App\Domain\Intelligence\CashFlow\Stratum;

/**
 * §35's forward cash statement — *"generate a cash flow forecast for the next 90 days."*
 *
 * §41's fourth example question, and the one where the difference between a projection and a
 * promise does the most damage. The statement is built from documents that **exist today**: invoices
 * issued and not yet paid, bills received and not yet paid, confirmed orders not yet invoiced. It
 * is not a forecast of the business — no sale that has not been invoiced is in it — and every
 * balance after the opening one is a projection. §35's demand is that projected cash is never
 * presented as actual cash, and the only place that demand can be met is beside the number, so the
 * sentence travels in the payload in both languages and the direction repeats it as an instruction.
 *
 * `CashFlowEngine` is the same class `/analytics/cash-flow` calls.
 *
 * ## The second chain, which is the part a model will otherwise merge
 *
 * Closing cash counts only what is on a document. Recurring costs inferred from the ledger and
 * planning assumptions somebody entered by hand are added in a **separate** chain beside it, never
 * into it, and `shortfall_only_with_assumptions` exists for the case that matters most: a business
 * that looks solvent on its documents and runs out once the rent and the payroll it always pays are
 * put back in. A model that adds the two chains together has invented a balance; a model that
 * reports only the first has hidden the shortfall. Both failures are named in the direction.
 *
 * ## Why there is no `generate` here
 *
 * The verb in the question is "generate", and the honest answer is that nothing is generated: the
 * figures are read. The tool takes a horizon, a basis and a scenario and returns the statement the
 * screen shows. Writing a planning assumption is a separate, permissioned, human act
 * (`finance.plan_cash`) and no tool of the assistant's performs it.
 */
final class CashFlowTool implements AiTool, OpensMore
{
    public function key(): string
    {
        return 'cash_flow_plan';
    }

    public function purpose(): string
    {
        return 'The forward cash statement: opening cash, money expected in and out bucket by '
            .'bucket, closing cash, the lowest point and when it falls, and any period where cash '
            .'goes negative. Built only from documents that exist today — unpaid invoices and '
            .'bills, confirmed orders not yet invoiced — so it is a projection of what is already '
            .'committed, never a forecast of the business and never a bank balance. Recurring costs '
            .'and hand-entered planning assumptions are reported in a second chain beside the '
            .'closing figure and are never added into it. Use this for "will I have enough cash", '
            .'"when do I run short" and any question about the next N days of cash.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'days' => [
                    'type' => 'integer',
                    'minimum' => Horizon::MIN_DAYS,
                    'maximum' => Horizon::MAX_DAYS,
                    'description' => 'How many days ahead. Defaults to 90.',
                ],
                'basis' => [
                    'type' => 'string',
                    'enum' => CashFlowEngine::BASES,
                    'description' => 'confirmed: only documents with an agreed date. expected: those '
                        .'plus dates estimated from how this customer actually pays. Defaults to expected.',
                ],
                'scenario' => [
                    'type' => 'string',
                    'enum' => Scenario::ALL,
                    'description' => 'How late money is assumed to arrive: optimistic, base or '
                        .'conservative. Defaults to base.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Buckets and balances. Which customers owe what is on the receivables screens, not here.
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        // The route's own grant. The four figures inside it that need more — bank balances,
        // receivables, payables, expenses — are withheld by the engine, per reader, with a reason.
        return Permissions::FINANCE_VIEW;
    }

    /** What waits to be collected and paid, and the taxes among it, each behind a permission of its own. */
    public function opens(array $arguments): array
    {
        return [
            Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::FINANCE_VIEW_EXPENSES, Permissions::PURCHASES_VIEW, Permissions::FINANCE_VIEW_TAX,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE,
        ];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        if ($context->companyIds() === []) {
            throw ToolRefused::noCompanies();
        }

        $days = Argument::whole($arguments, 'days', 90, Horizon::MIN_DAYS, Horizon::MAX_DAYS);
        $basis = Argument::text($arguments, 'basis') ?? Stratum::EXPECTED;
        $scenario = Argument::text($arguments, 'scenario') ?? Scenario::BASE;

        if (! in_array($basis, CashFlowEngine::BASES, true)) {
            throw ToolRefused::badArguments('basis must be one of: '.implode(', ', CashFlowEngine::BASES).'.');
        }

        if (! in_array($scenario, Scenario::ALL, true)) {
            throw ToolRefused::badArguments('scenario must be one of: '.implode(', ', Scenario::ALL).'.');
        }

        // The grain the engine itself suggests for this length, so a 90-day answer is weekly and a
        // year is monthly. Asking for a grain is not offered: a statement with more buckets than it
        // can show is refused by the engine, and a model would meet that refusal with a retry loop.
        $horizon = Horizon::of(
            BusinessTime::today(),
            $days,
            Horizon::suggestGrain($days),
        );

        $statement = app(CashFlowEngine::class)->statement(
            MetricContext::from(
                app(CompanyContext::class),
                EngineReading::range([], 'today'),
                $context->currency,
                false,
            ),
            $horizon,
            $basis,
            $scenario,
        );

        $read = EngineReading::plain($statement->jsonSerialize());
        // How much and how many is what the balance needs. Which legal matter a fee is for and at which bank money stands is not.
        unset($read['inputs']['legal_costs']['items'], $read['inputs']['told_money']['items'], $read['inputs']['restricted_money']['items']);

        return new ToolResult(
            data: [
                'days' => $days,
                'grain' => $horizon->grain,
                'currency' => $context->currency,
                'statement' => $read,
                'has_shortfall' => $statement->hasShortfall(),
                'has_shortfall_only_with_assumptions' => $statement->shortfallOnlyWithAssumptions(),
                'bases' => CashFlowEngine::BASES,
                'scenarios' => Scenario::ALL,
                'strata' => EngineReading::plain(Stratum::definitions()),
            ],
            classification: Classification::CONFIDENTIAL,
            note: [
                'en' => 'Every balance after the opening one is a projection from documents that '
                    .'exist today. It is not a bank balance and not a forecast of the business: no '
                    .'sale that has not been invoiced is in it. Closing cash counts only what is on '
                    .'a document or a filed tax return; recurring costs, planning assumptions, agreed '
                    .'legal costs and tax worked out from approved rules are reported beside it, never into it.',
                'ar' => 'كل رصيد بعد الرصيد الافتتاحي إسقاط من مستندات قائمة اليوم. وهو ليس رصيداً '
                    .'بنكياً ولا توقّعاً للنشاط: فما لم يُفوتر من مبيعات ليس فيه. ويحتسب النقد '
                    .'الختامي ما على المستندات والإقرارات الضريبية المُقدَّمة فقط؛ أما التكاليف المتكرّرة '
                    .'وافتراضات التخطيط والتكاليف القانونية المتفق عليها والضريبة المحتسبة من القواعد '
                    .'المعتمدة فتُعرض بجانبه لا فيه.',
            ],
            direction: 'Never call any of these figures a bank balance or describe the statement as '
                .'a forecast of the business. Keep the two chains apart: do not add '
                .'`closing_cash_with_assumptions` to `closing_cash`, and do not report only the '
                .'first when `shortfall_only_with_assumptions` is true — that case (solvent on the '
                .'documents, short once the recurring costs are put back) is the single most '
                .'important thing this statement can say. Name the basis and the scenario, because '
                .'the same business is solvent under one and short under another. Where a figure '
                .'inside the statement reports itself unavailable, say which permission or which '
                .'measurement was missing rather than treating it as nought. Report `warnings` '
                .'rather than smoothing over them.',
        );
    }
}
