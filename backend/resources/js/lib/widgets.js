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

import { hueOfMetric } from './metricHues.js';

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
        // A percentage figure moves in points, not in per cent of a per cent. The engine sends both
        // channels and fills one of them, and `changeChannel` reads whichever it filled.
        percent: total.percent ?? null,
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
    'strategy.control-tower': '/strategy',
};

export function panelRoute(source) {
    return PANEL_ROUTES[source] ?? null;
}

/** The mark of the page a panel is about, and the hue of its matter. */
const PAGES = {
    financial_summary: ['finance', 'finance', 'violet'],
    subscription_metrics: ['subscriptions.movement', 'subscriptions', 'orchid'],
    forecast: ['analytics.forecast', 'outlook', 'sky'],
    cash_flow_forecast: ['cash-flow.statement', 'cash', 'azure'],
    abc_analysis: ['analytics.abc', 'abc', 'violet'],
    smart_reorder: ['analytics.reorder', 'reorder', 'amber'],
    data_quality: ['admin.data-quality', 'quality', 'teal'],
    insights: ['insights', 'insights', 'lime'],
    expense_analysis: ['finance.expenses', 'expenses', 'coral'],
    target_achievement: ['targets', 'targets', 'violet'],
    legal_standing: ['legal.control-tower', 'legal', null],
    strategy_tower: ['strategy.control-tower', 'strategy', null],
    enterprise_view: ['enterprise.view', 'enterprise', null],
};
export const markOf = (kind) => PAGES[kind]?.[1] ?? null;
export const sourceOf = (kind) => PAGES[kind]?.[0] ?? null;

/** Matters that stand as whole blocks of colour at once on one dashboard. */
const MOST_BLOCKS = 4;

/**
 * What each part of a dashboard wears, in its order. The first drawing leads and stands on ink. A figure, or the way to a page,
 * wears the hue of its matter where it is the first of that matter, so that a dashboard of ten figures is not ten blocks of colour.
 */
export function dressOf(widgets) {
    const worn = new Set();
    let hasLead = false;

    return widgets.map((widget) => {
        if (widget.state === 'ok' && isChart(widget.kind) && !hasLead) {
            hasLead = true;
            return { rank: 'lead', hue: null };
        }
        const first = widget.meta?.definitions?.find(({ id }) => id === metricsOf(widget)[0]);
        const hue = widget.state === 'ok' && widget.kind === 'kpi' ? hueOfMetric(first) : widget.state === 'panel' ? PAGES[widget.kind]?.[2] ?? null : null;
        if (!hue || worn.has(hue) || worn.size >= MOST_BLOCKS) return { rank: null, hue: null };
        worn.add(hue);

        return { rank: null, hue };
    });
}

/** What a part asks, without where it stands and what it is called: two that ask the same have the same answer. */
export const questionOf = ({ kind, metrics, dimensions, grain, compare, tax, currency, limit, sort, direction, range }) => JSON.stringify([metrics ?? [], dimensions ?? [], grain ?? null, compare ?? 'none', tax ?? null, currency ?? null, limit ?? 10, sort ?? null, sort ? direction ?? 'desc' : null, range?.preset ?? null, isFigure(kind)]);

/** The same question for the page where questions are put, over the days and companies of the page unless the part has its own. */
export function askOf(widget, page, company = null) {
    const ask = { ...page, metrics: widget.metrics ?? [], dimensions: widget.dimensions ?? [], limit: widget.limit ?? 10, totals: true };
    ['grain', 'tax', 'sort', 'currency'].forEach((key) => { if (widget[key] !== null && widget[key] !== undefined) ask[key] = widget[key]; });
    if (widget.sort) ask.direction = widget.direction ?? 'desc';
    if (widget.compare && widget.compare !== 'none') ask.compare = widget.compare;
    else delete ask.compare;
    if (widget.range?.preset) { ask.range = widget.range.preset; delete ask.start; delete ask.end; }
    if (company !== null) ask.companies = [company];

    return ask;
}

/** The grid span a widget asks for, clamped to what the grid actually has. */
export function spanOf(widget, columns) {
    const width = Math.max(1, Math.min(Number(widget?.width ?? 1), columns));
    const height = Math.max(1, Math.min(Number(widget?.height ?? 1), 3));

    return { width, height };
}
