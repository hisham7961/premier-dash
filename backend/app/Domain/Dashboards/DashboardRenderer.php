<?php

declare(strict_types=1);

namespace App\Domain\Dashboards;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Models\Dashboard;
use App\Models\User;
use Throwable;

/**
 * Answering a dashboard, one widget at a time — V3 §38.
 *
 * Three rules, and each is the answer to a way this could go wrong.
 *
 * **Every widget is authorised when it runs, not when it was saved.** §38:
 * *"Revalidate authorization for every widget execution."* A widget's coarse permission is
 * checked here and the figure-level gates are checked again inside `QueryEngine`, against the
 * user passed in. A dashboard shared by a finance manager therefore shows a sales reader the
 * widgets they may see and refuses the rest in place, saying so.
 *
 * **The scope comes from the request, never from the row.** The stored dashboard may name a
 * company, and that NARROWS: the company is intersected with what the reader holds. A company
 * the reader does not hold produces an empty scope and an honest refusal, never a figure.
 *
 * **One widget's failure is that widget's.** A dashboard is a page of independent questions,
 * and a single unanswerable one must not take the other eleven with it. Each is caught and
 * returned as a stated reason, which is also the only way a reader can tell "no data" from
 * "this did not run".
 */
final class DashboardRenderer
{
    public const OK = 'ok';

    public const NOT_PERMITTED = 'not_permitted';

    public const NO_COMPANY = 'no_company_in_scope';

    public const FAILED = 'failed';

    public const PANEL = 'panel';

    public function __construct(
        private readonly QueryEngine $engine,
        private readonly ComparisonEngine $comparisons,
    ) {}

    /**
     * @param  list<int>  $companyIds  the reader's resolved scope, already intersected with their grant
     * @return list<array<string, mixed>>
     */
    public function render(
        Dashboard $dashboard,
        User $user,
        array $companyIds,
        DateRange $pageRange,
        MetricContext $context,
    ): array {
        $scope = $this->scope($dashboard, $companyIds);

        return array_map(
            fn (array $widget): array => $this->one($widget, $user, $scope, $pageRange, $context),
            $dashboard->layout(),
        );
    }

    /**
     * The companies this dashboard may read: the reader's scope, narrowed by the dashboard's
     * own company if it names one. Never widened — a dashboard is a view, not a grant.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    private function scope(Dashboard $dashboard, array $companyIds): array
    {
        if ($dashboard->company_id === null) {
            return $companyIds;
        }

        return array_values(array_intersect($companyIds, [(int) $dashboard->company_id]));
    }

    /**
     * @param  array<string, mixed>  $widget
     * @param  list<int>  $scope
     * @return array<string, mixed>
     */
    private function one(
        array $widget,
        User $user,
        array $scope,
        DateRange $pageRange,
        MetricContext $context,
    ): array {
        $kind = (string) ($widget['kind'] ?? '');
        $spec = WidgetKind::get($kind);

        if ($spec === null) {
            return $this->refuse($widget, self::FAILED, 'This widget is of a kind the product no longer offers.');
        }

        $permission = $spec['permission'] ?? null;

        if ($permission !== null && ! $user->hasPermission($permission)) {
            return $this->refuse(
                $widget,
                self::NOT_PERMITTED,
                'Your permissions do not open this widget.',
            );
        }

        if ($scope === []) {
            return $this->refuse(
                $widget,
                self::NO_COMPANY,
                'This dashboard is about a company you do not have access to.',
            );
        }

        if (! WidgetKind::isQuery($kind)) {
            // A panel widget's data belongs to the engine that owns the figure, and it is read
            // through that engine's own endpoint — named here, never in the stored widget, so a
            // shared dashboard cannot aim one somewhere else. That endpoint checks the same
            // permission again and resolves its own company scope, which is where a panel's
            // authorisation is revalidated.
            return [
                ...$this->envelope($widget, $kind),
                'state' => self::PANEL,
                'source' => $spec['source'],
                // Whose answer it is, for a panel that shows some of it here: this dashboard's
                // companies, which its own endpoint holds against the reader again.
                'companies' => $scope,
                'range' => $this->rangeName($widget, $pageRange),
                // Which part of which page, for the one panel that is told it.
                ...array_intersect_key($widget, ['view' => true, 'block' => true]),
            ];
        }

        try {
            return [
                ...$this->envelope($widget, $kind),
                'state' => self::OK,
                ...$this->answer($widget, $user, $scope, $pageRange, $context),
            ];
        } catch (InvalidAnalyticsQuery $cause) {
            // The engine refuses an unpermitted figure with a 403, and that is a different
            // thing from a question it could not answer: "your role does not open this" needs
            // to read as a permission on the dashboard, not as a fault.
            return $this->refuse(
                $widget,
                $cause->status === 403 ? self::NOT_PERMITTED : self::FAILED,
                // The analytics engine's own refusal, composed from the owner's own widget
                // settings against the registries. Nothing of Odoo's reaches it: a fault from
                // the connection is the `Throwable` arm below, which deliberately says nothing.
                // @redaction-exempt — this application's own sentence, as described above.
                $cause->getMessage(),
            );
        } catch (Throwable) {
            // The reason is deliberately not the exception's text: a database error's message
            // is not something to put on a dashboard, and a widget that fails has already been
            // reported through the application's own error handling.
            return $this->refuse($widget, self::FAILED, 'This widget could not be answered just now.');
        }
    }

    /**
     * @param  array<string, mixed>  $widget
     * @param  list<int>  $scope
     * @return array<string, mixed>
     */
    private function answer(
        array $widget,
        User $user,
        array $scope,
        DateRange $pageRange,
        MetricContext $context,
    ): array {
        $range = $this->range($widget, $pageRange);
        $query = AnalyticsQuery::fromArray($this->question($widget), $user, $range);
        $mode = (string) ($widget['compare'] ?? ComparisonMode::NONE);

        /*
         * The context the engine computes against is built per widget, not per page: a widget
         * may carry its own period and its own reporting currency, and the comparison engine
         * reads the period from the context rather than from the query. The company scope is
         * narrowed to this dashboard's, which `withCompanies` can only intersect.
         */
        $context = $context->withRange($range)->withCompanies($scope);

        if (($widget['currency'] ?? null) !== null) {
            $context = $context->withCurrency((string) $widget['currency']);
        }

        if ($mode !== ComparisonMode::NONE) {
            $comparison = $this->comparisons->run($query, $context, $mode, null, null);

            return [
                'rows' => $comparison['rows'],
                'totals' => (object) $comparison['totals'],
                'metrics' => $comparison['current']->metrics,
                'total_groups' => $comparison['total_groups'],
                'meta' => [...$comparison['current']->meta, 'comparison' => $comparison['meta']],
                'range' => ['start' => $range->start->toDateString(), 'end' => $range->end->toDateString()],
            ];
        }

        $result = $this->engine->run($query, $context);

        return [
            'rows' => $result->rows,
            'totals' => (object) $result->totals,
            'metrics' => $result->metrics,
            'total_groups' => $result->totalGroups,
            'meta' => $result->meta,
            'range' => ['start' => $range->start->toDateString(), 'end' => $range->end->toDateString()],
        ];
    }

    /**
     * The widget's configuration as the analytics engine takes it.
     *
     * Only keys the layout validated are passed on, and nothing is added: no company list, no
     * permission, no raw expression. `AnalyticsQuery::fromArray` then resolves every name
     * against the registries and against this reader.
     *
     * @param  array<string, mixed>  $widget
     * @return array<string, mixed>
     */
    private function question(array $widget): array
    {
        $question = [
            'metrics' => $widget['metrics'] ?? [],
            'dimensions' => $widget['dimensions'] ?? [],
            'limit' => $widget['limit'] ?? 10,
            'totals' => true,
        ];

        foreach (['grain', 'tax', 'sort'] as $key) {
            if (($widget[$key] ?? null) !== null) {
                $question[$key] = $widget[$key];
            }
        }

        if (($widget['sort'] ?? null) !== null) {
            $question['direction'] = $widget['direction'] ?? 'desc';
        }

        return $question;
    }

    /** @param array<string, mixed> $widget */
    private function range(array $widget, DateRange $pageRange): DateRange
    {
        $range = $widget['range'] ?? null;

        if (! is_array($range)) {
            return $pageRange;
        }

        $preset = (string) ($range['preset'] ?? '');

        if ($preset === 'custom') {
            return DateRange::of($range['start'], $range['end']);
        }

        return $preset === '' ? $pageRange : DateRange::preset($preset);
    }

    /**
     * @param  array<string, mixed>  $widget
     * @return array<string, string>
     */
    private function rangeName(array $widget, DateRange $pageRange): array
    {
        $range = $this->range($widget, $pageRange);

        return ['start' => $range->start->toDateString(), 'end' => $range->end->toDateString()];
    }

    /**
     * @param  array<string, mixed>  $widget
     * @return array<string, mixed>
     */
    private function envelope(array $widget, string $kind): array
    {
        return [
            'id' => $widget['id'] ?? null,
            'kind' => $kind,
            'title' => $widget['title'] ?? null,
            'title_ar' => $widget['title_ar'] ?? null,
            'width' => $widget['width'] ?? 1,
            'height' => $widget['height'] ?? 1,
        ];
    }

    /**
     * @param  array<string, mixed>  $widget
     * @return array<string, mixed>
     */
    private function refuse(array $widget, string $state, string $reason): array
    {
        return [
            ...$this->envelope($widget, (string) ($widget['kind'] ?? '')),
            'state' => $state,
            'reason' => $reason,
        ];
    }
}
