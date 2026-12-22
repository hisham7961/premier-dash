/*
 * Reading a rendered dashboard widget — V3 §38.
 *
 * The server answers each widget with a state and, for the ones it could answer, the same
 * envelope the Data Explorer gets: `rows`, `totals`, `metrics`, `meta`. This module is the
 * small amount of reading that sits between that envelope and the components that draw it,
 * kept out of the page because it is the part that can be quietly wrong.
 *
 * The one thing worth stating twice: with a comparison asked for, a total is a DELTA —
 * `{ current, comparison, absolute, percent, direction }` — and without one it is a METRIC —
 * `{ state, value, currency, decimals }`. They are different shapes in the same slot, and
 * reading one as the other is how a dashboard comes to show a percentage where a figure
 * belongs. `figureOf` returns both parts, whichever shape arrived.
 */

/** Which view `AnalysisView` should draw for a widget kind. */
const VIEWS = {
    line_chart: 'line',
    area_chart: 'area',
    bar_chart: 'bar',
    donut_chart: 'donut',
    ranking: 'bar',
    data_table: 'table',
};

export function viewFor(kind) {
    return VIEWS[kind] ?? 'table';
}

export function isChart(kind) {
    return kind in VIEWS;
}

export function isFigure(kind) {
    return kind === 'kpi' || kind === 'scorecard';
}

/** A delta carries the period's own figure under `current`; a plain metric is the figure. */
function looksLikeDelta(total) {
    return Boolean(total) && typeof total === 'object' && 'current' in total && 'direction' in total;
}

/**
 * One figure out of a widget's totals, with its movement if a comparison was asked for.
 *
 * @returns {{ metric: object|null, percent: object|null, points: object|null, direction: string|null, favourable: any }}
 */
export function figureOf(widget, metricId) {
    const total = widget?.totals?.[metricId] ?? null;

    if (!looksLikeDelta(total)) {
        return { metric: total, percent: null, points: null, direction: null, favourable: null };
    }

    return {
        metric: total.current ?? null,
        // A percentage figure moves in points, not in per cent of a per cent. The engine says
        // which it sent by naming the slot, so this reads its answer rather than guessing from
        // the metric's own type.
        percent: total.points === undefined ? (total.percent ?? null) : null,
        points: total.points ?? null,
        direction: total.direction ?? null,
        favourable: total.favourable ?? null,
    };
}

/** The metrics a widget drew, in the order it asked for them. */
export function metricsOf(widget) {
    return Array.isArray(widget?.metrics) ? widget.metrics : [];
}

/**
 * Where a panel widget's own screen lives.
 *
 * The route is chosen here, from the `source` the SERVER sent — which comes from the widget
 * registry and never from the stored configuration — so a shared dashboard cannot send anybody
 * anywhere its author chose.
 */
const PANEL_ROUTES = {
    finance: '/finance',
    'finance.expenses': '/finance',
    'subscriptions.movement': '/subscriptions',
    'analytics.forecast': '/outlook',
    'cash-flow.statement': '/cash-flow',
    'analytics.abc': '/abc',
    'analytics.reorder': '/reorder',
    'admin.data-quality': '/admin/data-quality',
    insights: '/insights',
    targets: '/targets',
    'legal.control-tower': '/legal',
};

export function panelRoute(source) {
    return PANEL_ROUTES[source] ?? null;
}

/** The grid span a widget asks for, clamped to what the grid actually has. */
export function spanOf(widget, columns) {
    const width = Math.max(1, Math.min(Number(widget?.width ?? 1), columns));
    const height = Math.max(1, Math.min(Number(widget?.height ?? 1), 3));

    return { width, height };
}
