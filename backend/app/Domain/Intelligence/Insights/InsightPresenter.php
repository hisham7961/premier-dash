<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\InsightDecision;
use App\Models\OdooConnection;

/**
 * One finding, in the shape V3 §39 asks an executive decision workspace to publish it.
 *
 * §39: "Each insight must include: company; connection; relevant period; measured evidence;
 * severity; possible management action; linked source report; data quality limitations." Six of the
 * eight are the detector's own and are carried on {@see Insight}. The other two - company and
 * connection - are names rather than figures, and resolving them in each detector would mean a
 * dozen detectors each loading the same two tables.
 *
 * So they are resolved here, once per request, from the scope the request already resolved. A
 * presenter rather than a method on `Insight` for the same reason: the value object is computed in
 * a detector that has no business loading a company name, and this is read by the endpoint, the
 * daily brief and the assistant's own tool, which must not describe a finding differently from the
 * screen it came from.
 *
 * ## The period
 *
 * A finding about the selected period says nothing about its period and takes the requested range.
 * A forward-looking finding - a renewal due next month, a forecast shortage - carries its own, and
 * the two must never be confused: an owner reading "September" above a figure drawn from October is
 * being misled by the label rather than the number.
 */
final class InsightPresenter
{
    /** @param array<int, array{id: int, name: string, connection_id: int}> $companies */
    private function __construct(
        private readonly array $companies,
        /** @var array<int, string> */
        private readonly array $connections,
    ) {}

    /**
     * Load the names once, for the companies this request resolved.
     *
     * Reads through the resolved scope and not through the request: a finding can only be about a
     * company the scope allowed, so a name looked up here is a name the reader was already shown.
     */
    public static function for(CompanyContext $scope): self
    {
        $companies = [];
        $connectionIds = [];

        foreach ($scope->companies() as $company) {
            /** @var Company $company */
            $companies[(int) $company->id] = [
                'id' => (int) $company->id,
                'name' => $company->displayName(),
                'connection_id' => (int) $company->odoo_connection_id,
            ];
            $connectionIds[(int) $company->odoo_connection_id] = true;
        }

        $connections = $connectionIds === []
            ? []
            : OdooConnection::query()
                ->whereIn('id', array_keys($connectionIds))
                ->pluck('name', 'id')
                ->map(static fn ($name): string => (string) $name)
                ->all();

        return new self($companies, array_map(static fn ($n): string => (string) $n, $connections));
    }

    /**
     * The days this finding's evidence covers.
     *
     * @return array{start: string, end: string}
     */
    public function periodFor(Insight $insight, DateRange $range): array
    {
        if ($insight->period !== null) {
            return $insight->period;
        }

        return ['start' => $range->startDate(), 'end' => $range->endDate()];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(
        Insight $insight,
        DateRange $range,
        bool $arabic,
        ?InsightDecision $decision = null,
    ): array {
        $period = $this->periodFor($insight, $range);

        return [
            'kind' => $insight->kind,
            'subject' => $insight->subject,
            'severity' => $insight->severity,
            'direction' => $insight->direction,
            'title' => $this->sentence($insight->title, $arabic),
            'body' => $this->sentence($insight->body, $arabic),
            'method' => $this->sentence($insight->method, $arabic),
            // §39's "possible management action". A next step, never a cause - §39 forbids
            // inventing those, and the detector that wrote this knows only what it measured.
            'action' => $this->sentence($insight->action, $arabic),
            'figures' => $insight->figures,
            'where' => $insight->where,
            'report' => $this->report($insight, $arabic),
            // §39's "data quality limitations", stated by the detector that knows them rather than
            // written once for the screen. An empty list means the detector claims none.
            'limitations' => array_map(
                fn (array $said): string => (string) $this->sentence($said, $arabic),
                $insight->limitations,
            ),
            'period' => $period,
            'companies' => $this->companiesOf($insight),
            'connections' => $this->connectionsOf($insight),
            // The key a decision is filed against, handed to the client so that dismissing a card
            // does not require the client to reproduce the server's hashing.
            'fingerprint' => $insight->fingerprint($period),
            'decision' => $decision === null ? null : [
                'state' => $decision->state,
                'note' => $decision->note,
                'follow_up_on' => $decision->follow_up_on?->toDateString(),
                'decided_at' => $decision->updated_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * What a detector said, with every day in it as a person writes one. The detectors keep it as the
     * record has it, set off from the sentence round it, which a day in words needs no longer.
     *
     * @param  array{en: string, ar: string}|null  $said
     */
    private function sentence(?array $said, bool $arabic): ?string
    {
        $locale = $arabic ? 'ar' : 'en';

        return $said === null ? null : preg_replace_callback(
            '/\x{2066}?(?<![\d-])(\d{4}-\d{2}-\d{2})(?![\d-])\x{2069}?/u',
            static fn (array $day): string => PeriodName::day($day[1], $locale),
            $said[$locale],
        );
    }

    /**
     * The report that holds the records behind the figure.
     *
     * Looked up in the catalogue rather than trusted: a detector naming a report that has been
     * renamed would otherwise publish a link to nothing. `InsightContractTest` asserts every
     * declared id exists, so this arm is the runtime half of a guarantee the suite already makes.
     *
     * @return array<string, mixed>|null
     */
    private function report(Insight $insight, bool $arabic): ?array
    {
        $report = $insight->report;

        if ($report === null || ! ReportCatalogue::has($report['id'])) {
            return null;
        }

        $definition = ReportCatalogue::get($report['id']);

        return [
            'id' => $report['id'],
            'label' => $arabic ? $definition->labelAr : $definition->label,
            'query' => $report['query'] ?? [],
        ];
    }

    /** @return list<array{id: int, name: string}> */
    private function companiesOf(Insight $insight): array
    {
        $named = [];

        foreach ($insight->companyIds as $id) {
            $company = $this->companies[(int) $id] ?? null;

            if ($company === null) {
                continue;
            }

            $named[] = ['id' => $company['id'], 'name' => $company['name']];
        }

        return $named;
    }

    /**
     * Which Odoo installations the figures came from.
     *
     * §39 asks for the connection beside the company, and in a platform that reads several Odoo
     * databases that is not a formality: two companies of the same name on two connections are two
     * businesses, and a combined figure that does not say which installations it spans is a figure
     * a reader cannot check.
     *
     * @return list<array{id: int, name: string}>
     */
    private function connectionsOf(Insight $insight): array
    {
        $ids = [];

        foreach ($insight->companyIds as $id) {
            $company = $this->companies[(int) $id] ?? null;

            if ($company !== null) {
                $ids[$company['connection_id']] = true;
            }
        }

        $named = [];

        foreach (array_keys($ids) as $connectionId) {
            $named[] = [
                'id' => (int) $connectionId,
                'name' => $this->connections[$connectionId] ?? 'Not recorded',
            ];
        }

        return $named;
    }
}
