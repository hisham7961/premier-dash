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
use App\Domain\Business\Subscriptions\RenewalSchedule;
use App\Domain\Business\Subscriptions\SubscriptionCohorts;
use App\Domain\Business\Subscriptions\SubscriptionCoverage;
use App\Domain\Business\Subscriptions\SubscriptionMovement;
use App\Domain\Support\PeriodName;

/**
 * §17's recurring revenue, read by the model from the same four answers the screens read.
 *
 * *"Compare the recurring revenue of my SaaS companies"* is §41's first example question, and
 * before this tool existed the assistant could not answer it at all: the subscription fact source
 * is a snapshot, so the metric registry can state the recurring amount **as it stands** and nothing
 * about how it moved. Every figure that answers the question — new, expansion, contraction, churn,
 * the four retention rates, cohort survival, what is billing next — compares two observations of one
 * contract, and that comparison lives in `SubscriptionMovement`, `SubscriptionCohorts` and
 * `RenewalSchedule` rather than in a metric.
 *
 * So this is one tool over the four views `/api/v1/subscriptions/*` already serves, and it is
 * deliberately the *same* classes: the Subscription Intelligence screen and the assistant cannot
 * report a different churn for the same month.
 *
 * ## What the model is not allowed to do with it
 *
 * Three refusals in §17 are the reason the payload is shaped the way it is.
 *
 * - *"Never fabricate historical data that Odoo does not provide."* The bridge answers from what
 *   this platform **observed**, and when the window reaches back before the first observation it
 *   says so and narrows — `coverage` and `measured_from` both travel with the figures, and the
 *   direction tells the model to say which window it is actually describing.
 * - *"Do not infer active subscriptions merely from repeated invoices."* Nothing here reads
 *   invoices. A connection whose Odoo exposes no subscription source returns an unavailable answer
 *   with the reason, never an empty bridge that reads as "no churn".
 * - A renewal date is Odoo's own next invoice date and not a promise that the contract renews. The
 *   note says that in both languages, because a model given a list of forward dates will otherwise
 *   describe them as revenue it is going to receive.
 *
 * ## Why the cohort view re-authorises
 *
 * Cohort retention is a list of customers by the month they arrived, and the route behind it is
 * `sales.view_customers` where the other three are `sales.view`. A tool declares one permission, so
 * the extra one is checked here, against the reader, and refused by name — the same answer the HTTP
 * route would give, rather than a narrower view silently standing in for the one that was asked for.
 */
final class SubscriptionTool implements AiTool, OpensMore
{
    /** The four answers, in the order a question usually wants them. */
    private const VIEWS = ['movement', 'renewals', 'cohorts', 'coverage'];

    /** Renewals and cohort rows name customers, so both are capped before they are sent. */
    private const MAX_ROWS = 25;

    public function key(): string
    {
        return 'subscription_intelligence';
    }

    public function purpose(): string
    {
        return 'Recurring revenue and how it moved: the MRR bridge (opening, new, expansion, '
            .'contraction, churned, closing) with gross and net retention over a period, cohort '
            .'retention by arrival month, subscriptions billing inside a forward window, and what '
            .'history this platform has actually observed. Use this rather than query_metrics for '
            .'anything about change, churn, retention or renewals — the metric registry holds the '
            .'recurring amount as it stands now and cannot compare two moments. Every figure is '
            .'measured from observations this platform recorded; where the period reaches back '
            .'before the first observation the answer narrows and says so.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'view' => [
                    'type' => 'string',
                    'enum' => self::VIEWS,
                    'description' => 'movement: the recurring-revenue bridge and retention rates for '
                        .'the period. renewals: what bills inside the next N days. cohorts: retention '
                        .'by the month a customer arrived, and subscription lifetime. coverage: which '
                        .'connections are observed and from when. Defaults to movement.',
                ],
                'range' => [
                    'type' => 'string',
                    'description' => 'The period the bridge covers, as a named period such as '
                        .'this_month or last_90_days. Ignored by renewals, cohorts and coverage. '
                        .'Defaults to last_90_days.',
                ],
                'days' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => RenewalSchedule::MAX_DAYS,
                    'description' => 'For the renewals view: how many days ahead to look. Defaults to 30. '
                        .'Contracts whose billing date has already passed are returned apart from '
                        .'the window, under overdue_renewals, and are not counted in it.',
                ],
                'months' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => SubscriptionCohorts::HORIZON_MONTHS,
                    'description' => 'For the cohorts view: how many arrival months to report. Defaults to 6.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Renewals and cohorts name customers. The bridge does not, and reports itself `internal`
        // when it runs, but a tool declares the most sensitive thing it can return.
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        // §27's own key for the recurring-revenue book, not the coarse sales grant it was
        // carved out of. A tool runs in process and so cannot stack two middlewares the way
        // `/analytics/subscriptions/*` does; `Permissions::refinements()` is what makes the
        // single key mean both, so a reader refused the screen is refused the assistant too.
        return Permissions::SALES_VIEW_SUBSCRIPTIONS;
    }

    public function opens(array $arguments): array
    {
        return ($arguments['view'] ?? null) === 'cohorts' ? [Permissions::SALES_VIEW_CUSTOMERS] : [];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $companies = $context->companyIds();

        if ($companies === []) {
            throw ToolRefused::noCompanies();
        }

        $view = Argument::text($arguments, 'view') ?? 'movement';

        if (! in_array($view, self::VIEWS, true)) {
            throw ToolRefused::badArguments('view must be one of: '.implode(', ', self::VIEWS).'.');
        }

        return match ($view) {
            'renewals' => $this->renewals($arguments, $context),
            'cohorts' => $this->cohorts($arguments, $context),
            'coverage' => $this->coverage($context),
            default => $this->movement($arguments, $context),
        };
    }

    // ------------------------------------------------------------------ the four views

    /** @param  array<string, mixed>  $arguments */
    private function movement(array $arguments, ToolContext $context): ToolResult
    {
        // A quarter, because a month of a quarterly contract shows no renewal at all and reads as
        // a flat month. `last_90_days` is the shortest window in which every billing period in
        // `SubscriptionState::BILLING` has had a chance to come round at least once.
        $range = EngineReading::range($arguments, 'last_90_days');

        $bridge = SubscriptionMovement::make()->bridge(
            MetricContext::from(app(CompanyContext::class), $range, $context->currency, false),
            $range,
        );

        $available = ($bridge['available'] ?? false) === true;

        return new ToolResult(
            data: [
                'view' => 'movement',
                'period' => ['from' => $range->startDate(), 'to' => $range->endDate(), 'preset' => $range->preset],
                'bridge' => EngineReading::plain($bridge),
                'identity' => 'closing = opening + new + expansion − contraction − churned',
            ],
            classification: Classification::INTERNAL,
            note: $this->bridgeNote($bridge, $range->startDate()),
            direction: $available
                ? 'State the window the figures were actually measured over, which is `measured_from` '
                    .'to `measured_to` and may be shorter than the period asked for. Churn and '
                    .'contraction are different things and must not be added together. If '
                    .'`reconciles` is false, say the bridge does not add up rather than presenting '
                    .'its parts as if it did. If `rates_withheld` is true the four retention '
                    .'rates are withheld rather than measured: give `rates_reason` verbatim, and '
                    .'never read a withheld rate as nought, as a hundred per cent, or as '
                    .'unchanged. Any currency in `unconvertible` is excluded from every total '
                    .'— name it.'
                : 'Say that recurring revenue cannot be reported for this period and give the '
                    .'reason verbatim. Do not estimate it from invoices, and do not describe a '
                    .'missing measurement as no change.',
        );
    }

    /** @param  array<string, mixed>  $arguments */
    private function renewals(array $arguments, ToolContext $context): ToolResult
    {
        $days = Argument::whole($arguments, 'days', 30, 1, RenewalSchedule::MAX_DAYS);

        $window = RenewalSchedule::make()->dueWithin(
            $context->companyIds(),
            $days,
            $context->currency ?? 'KWD',
            self::MAX_ROWS,
        );

        // Both lists, because `dueWithin()` now partitions what bills inside the window from the
        // backlog behind it, and the assistant is entitled to the customers in either: a
        // contract whose billing date has already passed is the one a reader most wants named.
        [$entities, $sources] = $this->identities([
            ...($window['renewals'] ?? []),
            ...($window['overdue_renewals'] ?? []),
        ]);

        return new ToolResult(
            data: [
                'view' => 'renewals',
                'window' => ['from' => $window['from'], 'to' => $window['to'], 'days' => $window['days']],
                'currency' => $window['currency'],
                'total_monthly' => $window['total'],
                'total_is_complete' => $window['is_complete'],
                'count' => $window['count'],
                'customers' => $window['customers'],
                'overdue' => EngineReading::plain($window['overdue']),
                'overdue_total' => $window['overdue_total'],
                'overdue_customers' => $window['overdue_customers'],
                'renewals' => EngineReading::plain($window['renewals']),
                // Counted apart from the window rather than inside it: a date that has already
                // passed is not a renewal coming up, and summing the two would answer a
                // question about the next N days with a figure from before them.
                'overdue_renewals' => EngineReading::plain($window['overdue_renewals']),
                'rows_capped_at' => self::MAX_ROWS,
                'unconvertible' => EngineReading::plain($window['unconvertible']),
                'without_amount' => $window['without_amount'],
                'foreign_amounts_converted_on' => $window['converted_on'],
            ],
            classification: $entities === [] ? Classification::INTERNAL : Classification::CONFIDENTIAL,
            entities: $entities,
            sources: $sources,
            note: [
                'en' => implode('', array_map(static fn (array $note): string => $note['en'].' ', $window['notes']))
                    .'A billing date is the date Odoo expects to invoice on, not a promise that '
                    .'the contract will be renewed. Each amount is that contract\'s monthly figure, '
                    .'which is not what its next invoice will come to unless it bills monthly.',
                'ar' => implode('', array_map(static fn (array $note): string => $note['ar'].' ', $window['notes']))
                    .'تاريخ الفوترة هو التاريخ الذي يتوقّع أودو أن يُصدر فيه الفاتورة، لا وعداً '
                    .'بتجديد العقد. وكل مبلغ هو الرقم الشهري لذلك العقد، وليس ما ستبلغه فاتورته '
                    .'القادمة إلا إن كان يُفوتر شهرياً.',
            ],
            direction: 'Where `total_is_complete` is false, say what is missing beside the total. '
                .'Do not add the monthly amounts together and call the result expected '
                .'revenue for the window: a contract that bills annually appears once with a '
                .'monthly figure. Report the count, the window and the total as the three separate '
                .'things they are, and say that a due date is not a renewal.',
        );
    }

    /** @param  array<string, mixed>  $arguments */
    private function cohorts(array $arguments, ToolContext $context): ToolResult
    {
        // The route behind this view is the customer one. Same answer here, by name.
        if (! $context->user->hasPermission(Permissions::SALES_VIEW_CUSTOMERS)) {
            throw ToolRefused::notPermitted(Permissions::SALES_VIEW_CUSTOMERS);
        }

        $companies = $context->companyIds();
        $months = Argument::whole($arguments, 'months', 6, 1, SubscriptionCohorts::HORIZON_MONTHS);

        return new ToolResult(
            data: [
                'view' => 'cohorts',
                'months' => $months,
                'horizon_months' => SubscriptionCohorts::HORIZON_MONTHS,
                'retention' => EngineReading::plain(SubscriptionCohorts::retention($companies, $months)),
                'lifetime' => EngineReading::plain(SubscriptionCohorts::lifetime($companies)),
            ],
            classification: Classification::INTERNAL,
            // The two halves, said as they actually are. This used to tell the model that a
            // cohort was counted "from the month this platform first observed the contract,
            // not from the month the customer signed" — which was the observation half of the
            // answer and is not how membership works: `SubscriptionCohorts` cuts cohorts on
            // Odoo's own `first_contract_date`, the day the customer signed, and needs no
            // observation to do it. The direction and the figures beside it contradicted each
            // other in the same payload, and the one the model reads is the direction.
            direction: 'A cohort is cut on the month the customer first signed, from Odoo\'s own '
                .'first-contract date, so membership is complete however long this platform has '
                .'been watching. What happened to a cohort since is this platform\'s own '
                .'observation, so a month end before observation began is reported as unobserved '
                .'— say unobserved rather than nought retention, and do not read a short cohort '
                .'as a trend.',
        );
    }

    private function coverage(ToolContext $context): ToolResult
    {
        $coverage = SubscriptionCoverage::forCompanies($context->companyIds());

        return new ToolResult(
            data: [
                'view' => 'coverage',
                'connections' => EngineReading::plain($coverage),
            ],
            classification: Classification::INTERNAL,
            direction: 'This is the answer to "how far back can you tell me anything": a connection '
                .'with no observation has no recurring-revenue history at all, however long it has '
                .'been connected. Say the date observation began before quoting any change.',
        );
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The customers named in a renewal list, by id, so the minimiser tokenises them.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array{kind: string, id: int|string, name: ?string}>, 1: list<array{kind: string, id: int|string, label: string}>}
     */
    private function identities(array $rows): array
    {
        $entities = [];
        $sources = [];
        $seen = [];

        foreach ($rows as $row) {
            $name = $row['customer_name'] ?? null;

            if (! is_string($name) || trim($name) === '') {
                continue;
            }

            // The account and the number together: two accounts number their customers alike. One nobody
            // gave a number is known by its name and cannot be cited, but it is a name all the same.
            $key = $row['customer_key'] ?? null;
            $id = $key ?? $name;

            if (isset($seen[(string) $id])) {
                continue;
            }

            $seen[(string) $id] = true;
            $entities[] = ['kind' => 'customer', 'id' => $id, 'name' => $name];

            if ($key !== null) {
                $sources[] = ['kind' => 'customer', 'id' => $key, 'label' => $name];
            }
        }

        return [$entities, $sources];
    }

    /**
     * What the reader must be told about a bridge, in the answer rather than in a footnote.
     *
     * @param  array<string, mixed>  $bridge
     * @return array{en: string, ar: string}|null
     */
    private function bridgeNote(array $bridge, string $asked): ?array
    {
        if (($bridge['available'] ?? false) !== true) {
            $said = $bridge['basis'] ?? null;
            $saidAr = $bridge['basis_ar'] ?? null;

            return [
                'en' => is_string($said) && $said !== ''
                    ? $said
                    : 'Recurring revenue cannot be measured for this period.',
                'ar' => is_string($saidAr) && $saidAr !== ''
                    ? $saidAr
                    : 'تعذّر قياس الإيراد المتكرر لهذه الفترة.',
            ];
        }

        $from = (string) ($bridge['measured_from'] ?? $asked);

        // Withheld rates are a third reason to say something. A model handed four nulls with no
        // instruction will describe churn as unchanged, which is the one reading they must not
        // get — the owner's decision of 2026-12-19 withholds them rather than measuring them.
        $withheld = ($bridge['rates_withheld'] ?? false) === true;

        if ($from === $asked && ($bridge['reconciles'] ?? true) === true && ! $withheld) {
            return null;
        }

        $narrowed = $from !== $asked;

        return [
            'en' => ($narrowed
                ? 'Measured from '.PeriodName::day($from, 'en').' rather than '.PeriodName::day($asked, 'en').', because that is when this platform '
                    .'first observed these contracts. '
                : '')
                .(($bridge['reconciles'] ?? true) === true
                    ? ''
                    : 'The parts of the bridge do not add to its two ends, so treat each figure as '
                        .'its own measurement rather than as a decomposition.')
                .($withheld ? ' '.(string) ($bridge['rates_reason'] ?? '') : ''),
            'ar' => ($narrowed
                ? 'مقيس من '.PeriodName::day($from, 'ar').' لا من '.PeriodName::day($asked, 'ar').'، لأن ذلك أول ما لاحظت فيه هذه المنصة هذه العقود. '
                : '')
                .(($bridge['reconciles'] ?? true) === true
                    ? ''
                    : 'أجزاء الجسر لا تساوي طرفيه، فعامل كل رقم بوصفه قياساً مستقلاً لا تفكيكاً.')
                .($withheld ? ' '.(string) ($bridge['rates_reason_ar'] ?? '') : ''),
        ];
    }
}
