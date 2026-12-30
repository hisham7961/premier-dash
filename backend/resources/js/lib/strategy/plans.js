/*
 * What the pages of the plans share: the colour of each state the server sends, where a plan and its parts are
 * read, and a version as it is sent back. A part that is saved replaces the whole of that part by its keys, so
 * everything that was read goes back with what was changed.
 */
import { asWritten } from '../bilingual.js';
import { formatDate, formatNumber, quantityDecimals } from '../format.js';
import { formatDecimal, formatPercent } from '../money.js';
import { isAvailable } from '../metric.js';
import { sentenceOf } from './words.js';

export const KINDS = ['swot', 'pestle', 'forces', 'bcg', 'positioning', 'scenarios', 'capital'];
export const PLAN_STATES = ['draft', 'in_force', 'replaced', 'ended'];
export const WORK_STATES = ['not_begun', 'underway', 'held_up', 'done', 'dropped'];
export const SPANS = ['day', 'month', 'quarter', 'twelve_months'];
export const LEVELS = ['low', 'medium', 'high'];

export const VERSION_TONES = { draft: 'info', waiting: 'warning', in_force: 'positive', replaced: 'neutral', refused: 'warning', left: 'neutral', ended: 'neutral' };
export const GOAL_TONES = { reached: 'positive', on_track: 'positive', behind: 'warning', missed: 'danger', not_known: 'neutral' };
export const WORK_TONES = { not_begun: 'neutral', underway: 'info', held_up: 'warning', done: 'positive', dropped: 'neutral' };
export const REVIEW_TONES = { open: 'warning', settled: 'positive', set_aside: 'neutral', replaced: 'neutral' };
export const STEP_TONES = { found: 'positive', partly: 'info', missing: 'warning', later: 'neutral', withheld: 'neutral' };

export const planAt = (id, { version = null, tab = null } = {}) => ({ path: `/strategy/plans/${id}`, query: { ...(tab ? { tab } : {}), ...(version ? { version: String(version) } : {}) } });
export const analysisAt = (id) => `/strategy/analyses/${id}`;

/** `{ value, label }` as an option of a list. */
export const optionOf = ({ value, label }, locale) => ({ value, label: sentenceOf(label, locale) });
export const choicesFrom = (codes, word) => codes.map((value) => ({ value, label: word(value) }));

const number = (value, locale) => formatNumber(value, { locale, decimals: quantityDecimals(value) });

/** A plain value of a key result in the unit it is counted in: `12,000 KWD`, `45%`, `3 shops`. */
export function amountOf(value, { unit, currency, measure }, locale) {
    if (value === null || value === undefined || value === '') return null;
    if (currency) return `${formatDecimal(value, { decimals: quantityDecimals(value), locale })} ${currency}`;
    if (['percent', 'percentage'].includes(unit)) return formatPercent(value, { locale, decimals: Math.min(quantityDecimals(value), 2) });

    return measure === 'counted' && unit ? asWritten(`${number(value, locale)} ${unit}`) : number(value, locale);
}

/** The goal of a version that is known by this key, with what it is counted in. The key stays from one version to the next. */
export const goalIn = (version, key) => version.objectives.flatMap((objective) => objective.key_results).find((one) => one.key === key) ?? {};

/** What is taken for granted of a figure, counted in what that figure was when the line was written. */
export const countedIn = (assumption) => ({ currency: assumption?.was?.value?.currency ?? null });

/** What a changed line of a version was (`was`) and is (`now`) counted in. That can have changed with it. */
export function unitOfChange(version, { part, key, fields, counted_in }, side) {
    const changed = Object.fromEntries(fields.map((one) => [one.field, one[side]]));
    if (part !== 'key_results') {
        // An assumption can watch another figure than it did, and the server says what each of the two was counted in.
        return counted_in ? counted_in[side] ?? {} : countedIn(version.assumptions.find((one) => one.key === key));
    }
    const line = goalIn(version, key);

    return {
        unit: 'unit' in changed ? changed.unit : line.unit,
        currency: 'currency' in changed ? changed.currency : line.currency,
        measure: 'metric' in changed ? (changed.metric === null ? 'counted' : 'metric') : line.measure,
    };
}

/** The same of a figure, or null where it is not known. */
export function figureOf(metric, line, locale) {
    if (!isAvailable(metric)) return null;
    // What was worked out of two counts is no finer than a tenth: nobody opens 1.505 shops.
    const value = line.measure === 'counted' && quantityDecimals(metric.value) > 1 ? Number(metric.value).toFixed(1) : metric.value;

    return amountOf(value, { ...line, currency: metric.currency ?? null }, locale);
}

/** Where a key result stands between where it began (0) and what is wanted (1), and where it should stand today. Null where no way can be drawn. */
export function wayOf(line) {
    const plain = (metric) => (isAvailable(metric) ? Number(metric.value) : null);
    const [from, to] = [plain(line.baseline), line.target === null || line.target === undefined ? null : Number(line.target)];
    if (from === null || to === null || from === to) return null;
    const part = (value) => (value === null ? null : (value - from) / (to - from));

    return { now: part(plain(line.actual)), due: part(plain(line.expected_now)) };
}

export const isLate = ({ state }) => ['behind', 'missed'].includes(state.value);

/** The late one that is farthest from where it should be today, with the figures of both. Null where nothing late can be placed. */
export function farthestBehind(lines) {
    const late = lines.filter(isLate).map((line) => ({ line, way: wayOf(line) })).filter(({ way }) => way?.now != null && way?.due != null);

    return late.sort((one, other) => (one.way.now - one.way.due) - (other.way.now - other.way.due))[0]?.line ?? null;
}

/** Sums in several currencies beside one another, never added. */
export const sumsOf = (sums, locale) => (sums ?? []).map(({ amount, currency, decimals }) => `${formatDecimal(amount, { decimals, locale })} ${currency}`);

/** `From … to …`, whichever of the two days is known. `word` reads `strategy.plans`. */
export function lastsFrom(from, to, word, locale) {
    if (!from && !to) return null;
    const values = { from: formatDate(from, locale), to: formatDate(to, locale) };

    return word(from && to ? 'days.fromTo' : from ? 'days.from' : 'days.to', values);
}

/* ── A version as it goes back ───────────────────────────────────────────────────────── */

const kept = (values) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== null && value !== undefined && value !== ''));

const keyResultOut = (one) => kept({
    key: one.key, name: one.name, measure: one.measure, better: one.better, baseline_on: one.baseline_on, target: one.target, target_on: one.target_on, person_id: one.person?.id, note: one.note,
    // Where a figure of the books began is read by the server and is nobody's to send.
    ...(one.measure === 'metric' ? { metric: one.metric, over: one.over } : { unit: one.unit, currency: one.currency, baseline: one.baseline?.value }),
});

/** Each part of a version as the address takes it, made of what the same address told. */
export const PARTS = {
    themes: (version) => version.themes.map(({ key, name, why, priority }) => kept({ key, name, why, priority })),
    assumptions: (version) => version.assumptions.map((one) => kept({ key: one.key, text: one.text, basis: one.basis?.value, source: one.source, evidence_ids: one.evidence_ids, metric: one.metric, over: one.metric ? one.over : null, expected: one.expected, tolerance: one.tolerance })),
    risks: (version) => version.risks.map(({ key, text, likelihood, effect, answer, person_id: person }) => kept({ key, text, likelihood, effect, answer, person_id: person })),
    objectives: (version) => version.objectives.map((one) => kept({ key: one.key, name: one.name, theme_key: one.theme_key, why: one.why, due_on: one.due_on, person_id: one.person?.id, key_results: one.key_results.map(keyResultOut) })),
    initiatives: (version) => version.initiatives.map((one) => kept({
        key: one.key, name: one.name, what: one.what, theme_key: one.theme_key, objective_keys: one.objective_keys ?? [], person_id: one.person?.id, starts_on: one.starts_on, due_on: one.due_on, country: one.country,
        budget: one.budget ? kept({ amount: one.budget.amount, currency: one.budget.currency, basis: one.budget.basis.value, source: one.budget.source }) : null, budget_id: one.budget_id,
        means: one.means ?? [], waits_for: one.waits_for ?? [], milestones: (one.milestones ?? []).map(({ key, name, on }) => ({ key, name, on })), project: one.project,
    })),
};

/** The part with one of its lines changed, added where `key` is null, or taken away where `line` is null. */
export function partWith(version, part, key, line) {
    const all = PARTS[part](version);
    if (key === null) return [...all, line];

    return line === null ? all.filter((one) => one.key !== key) : all.map((one) => (one.key === key ? { ...line, key } : one));
}

/** The objectives with one key result of one of them changed, added or taken away. */
export function objectivesWith(version, objective, key, line) {
    return PARTS.objectives(version).map((one) => {
        if (one.key !== objective) return one;
        const all = one.key_results;

        return { ...one, key_results: key === null ? [...all, line] : line === null ? all.filter((its) => its.key !== key) : all.map((its) => (its.key === key ? { ...line, key } : its)) };
    });
}
