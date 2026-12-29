/*
 * How a view is set out: what leads it, what that is made of, what wants a hand beside it, and what follows.
 *
 * The parts, their figures and their words are the server's, in its order. What is decided here is only where each stands: the
 * figure that answers the view stands large on the first piece, drawn from the part that makes it up; what asks for somebody is the
 * one block of lime; one or two others are blocks of their own colour, and the rest stand in a strip. A part that is told in
 * the opening is not told again under it, and none is left out.
 */
import { decimalSign } from '../money.js';
import { isAvailable, isEstimate, isRange } from '../metric.js';
import { OPENINGS, READ_ONE_BY_ONE, hueOfFigure } from './matters.js';
import { placeOf, unitOf } from './figures.js';
import { holdsNothing } from './blocks.js';

export const isKnown = (metric) => isAvailable(metric) || isRange(metric);
/** Where every figure of a part is an estimate, the word for it stands once. */
export const areAllEstimates = (metrics) => { const all = metrics.filter(isKnown); return all.length > 1 && all.every(isEstimate); };
const WANTS = ['act', 'watch'];
/** Sentences on how a figure is to be read want nobody. */
const READINGS = ['to_know', 'not_beside', 'not_whole', 'says', 'warning', 'else', 'wholes'];

/** Whether two figures can stand on one scale: the same unit, and one currency. */
export const isAlike = (one, other) => unitOf(one) === unitOf(other) && (one?.currency ?? null) === (other?.currency ?? null);

/** Whether what is known of the steps comes to the end they are given: a step nobody told is then named, and the drawing is still true. */
export function comesOut({ from, steps, to }) {
    const [begin, end] = [placeOf(from.value), placeOf(to.value)];
    if (begin === null || end === null) return false;
    const sum = steps.reduce((all, { value }) => all + (placeOf(value) ?? 0), begin);

    return Math.abs(sum - end) <= Math.max(Math.abs(begin), Math.abs(end)) * 0.0005 + 0.01;
}

/** What steps look like: they fall out of the first amount, they make up the last one, or they go both ways. */
export function wayOf({ steps }) {
    const signs = new Set(steps.map(({ value }) => (isAvailable(value) ? decimalSign(value.value) : 0)));
    if (signs.has(1) && signs.has(-1)) return 'bridge';

    return signs.has(1) ? 'parts' : 'falls';
}

const inBoth = (one) => (typeof one === 'object' ? { en: one?.said?.text ?? one?.text ?? '', ar: one?.said?.text_ar ?? one?.text_ar ?? one?.said?.text ?? one?.text ?? '' } : { en: String(one ?? ''), ar: String(one ?? '') });
/** What a row is called on a picture: its first cell, and where rows share that name the words beside it as well. */
function namesOf(block, rows) {
    const [first, second] = block.columns.filter(({ type, key }, at) => at === 0 || (type === 'words' && key !== block.columns[0].key)).map(({ key }) => key);
    const own = rows.map(({ cells }) => inBoth(cells[first]));
    const isShared = new Set(own.map(({ en }) => en)).size < own.length && second !== undefined;

    return rows.map(({ cells }, at) => {
        const also = inBoth(cells[second]);

        return isShared && also.en !== '' ? { text: `${own[at].en}, ${also.en}`, text_ar: `${own[at].ar}، ${also.ar}` } : cells[first]?.said ?? cells[first];
    });
}

/** The first column of figures the server calls a main one, or the one that is named, over rows that stand on one scale; null where they do not, and where all are as long as each other. */
export function barsOfTable(block, { by = null, most = 8 } = {}) {
    if (block.kind !== 'table') return null;
    const column = block.columns.find(({ key }) => key === by) ?? block.columns.find(({ type, is_main: isMain }) => type === 'figure' && isMain) ?? block.columns.find(({ type }) => type === 'figure');
    if (!column) return null;
    const rows = block.rows.slice(0, most);
    const values = rows.map(({ cells }) => cells[column.key] ?? null).filter((one) => placeOf(one) !== null);
    if (values.length < 2 || values.some((one) => !isAlike(one, values[0])) || new Set(values.map(placeOf)).size === 1) return null;
    const names = namesOf(block, rows);

    return { measure: column.title, bars: rows.map((row, at) => ({ key: row.key, title: names[at], value: row.cells[column.key] ?? { state: 'unavailable', value: null }, link: row.link, beside: null })) };
}

/** How the rows of a register stand, each state with how many and which: only where all of them are here, and where they do not all stand alike. */
export function standsOf(block) {
    if (block.pages > 1 || block.rows.length < (block.all ?? 0)) return null;
    const column = block.columns.find(({ type, is_main: isMain }) => type === 'state' && isMain) ?? block.columns.find(({ type }) => type === 'state');
    if (!column) return null;
    const all = new Map();
    for (const row of block.rows) {
        const cell = row.cells[column.key];
        if (!cell) continue;
        const name = JSON.stringify(cell.said);
        all.set(name, { said: cell.said, tone: cell.tone ?? null, rows: [...(all.get(name)?.rows ?? []), row] });
    }

    return all.size > 1 || [...all.values()][0]?.tone === 'act' ? [...all.values()] : null;
}

/** The figures of one row as a part of figures, called by its name: a table with a single row is read as what it says, and not as a table. */
function figuresOfRow(block, row, keys = null) {
    const name = row.cells[block.columns[0].key];

    return { key: `${block.key} row`, kind: 'figures', title: name?.said ?? name, says: name?.said ?? name, tiles: block.columns.filter(({ key, type }) => type === 'figure' && (keys === null || keys.includes(key)) && row.cells[key]).map(({ key, title }) => ({ key, title, value: row.cells[key], before: null, change: null, is_more_better: null, course: [], note: null, link: row.link })) };
}
/** The things beside each other by the first question they are asked, where all are told in one unit. */
function firstQuestionOf({ things, questions }) {
    const question = questions.find(({ values }) => things.every(({ key }) => placeOf(values[key]) !== null && placeOf(values[key]) >= 0 && isAlike(values[key], values[things[0].key])));

    return question ? { title: question.title, tiles: things.map(({ key, title, link }) => ({ key, title, value: question.values[key], link })) } : null;
}

const known = (values) => values.filter((value) => placeOf(value) !== null);

/** What the figure that leads is drawn from, or null where nothing here makes it up. A part that is no more than named is not taken for it by chance. */
function drawingOf(lead, tiles, blocks, wanted) {
    if (wanted === 'none') return null;
    if (wanted === 'percent') return { kind: 'percent' };
    const own = wanted && wanted !== 'figures' ? blocks.find(({ key }) => key === wanted) ?? null : null;
    const find = (kind, fits) => (own ? [own] : wanted ? [] : blocks).find((block) => block.kind === kind && fits(block)) ?? null;

    const steps = find('steps', (block) => comesOut(block) && block.steps.length > 1);
    if (steps) return { kind: 'steps', block: steps, isWhole: true };
    const course = find('course', (block) => block.lines.length <= 3 && known(block.lines[0].values).length > 2);
    if (course) return { kind: 'course', block: course, isWhole: true };
    const funnel = find('funnel', (block) => known(block.stages.map(({ value }) => value)).length > 1);
    if (funnel) return { kind: 'funnel', block: funnel, isWhole: true };
    if (own?.kind === 'bars' && !own.second) return { kind: 'bars', block: own, isWhole: true };
    if (own?.kind === 'paths') return { kind: 'paths', block: own };
    if (own?.kind === 'table') return barsOfTable(own) === null ? null : { kind: 'table', block: own };
    if (!lead) return null;
    if (lead.course?.filter((value) => value !== null).length > 2) return { kind: 'days' };
    const beside = tiles.filter(({ value }) => placeOf(value) !== null && placeOf(value) >= 0 && isAlike(value, lead.value));
    if (beside.length > (wanted === 'figures' ? 1 : 2) && beside.filter(({ value }) => placeOf(value) > 0).length > 1) return { kind: 'figures', tiles: beside.slice(0, 6) };
    if (unitOf(lead.value) === 'percent' && placeOf(lead.value) >= 0 && placeOf(lead.value) <= 100) return { kind: 'percent' };
    if (unitOf(lead.value) === 'count' && placeOf(lead.value) > 0) return { kind: 'dots' };

    return null;
}

/** A figure that says somebody is needed: a number of things of which fewer is better. */
const WAITS = /late|wrong|to_do|below|critical|bad|conflict|expired|left_over|failed|without|waiting|^open$/;
const isSignal = ({ key, value, is_more_better: isMoreBetter }) => isMoreBetter === false && WAITS.test(key) && unitOf(value) === 'count' && placeOf(value) > 0;

/** The same figures told in several currencies, by currency: never on one scale and never one of them for all. Null where there is one. */
export function byCurrency(tiles) {
    if (tiles.length < 2 || tiles.some(({ value }) => !value?.currency)) return null;
    const all = tiles.reduce((map, tile) => map.set(tile.value.currency, [...(map.get(tile.value.currency) ?? []), tile]), new Map());
    const sizes = new Set([...all.values()].map(({ length }) => length));

    return all.size > 1 && sizes.size === 1 && [...sizes][0] <= 2 ? [...all].map(([currency, of]) => ({ currency, tiles: of })) : null;
}

/**
 * @param {object[]} blocks the parts of a view, as the server gives them.
 * @param {string} view its key.
 * @returns {{ opening: object|null, rest: object[] }}
 */
export function composed(blocks, view) {
    const hint = OPENINGS[view] ?? {};
    const full = blocks.filter((block) => !holdsNothing(block));
    const needs = full.find((block) => block.kind === 'said' && !READINGS.includes(block.key) && block.sentences.some(({ tone }) => WANTS.includes(tone))) ?? null;
    const single = full.find(({ key, rows }) => key === hint.row && rows?.length === 1) ?? null;
    const figures = single ? figuresOfRow(single, single.rows[0]) : full.find(({ kind }) => kind === 'figures') ?? null;
    const each = full.find(({ key, rows }) => key === hint.currencies && rows?.length > 1) ?? null;
    if (each !== null) {
        const currencies = each.rows.map((row) => ({ currency: row.key, title: row.cells[each.columns[0].key], tiles: figuresOfRow(each, row, hint.of).tiles.filter(({ value }) => (placeOf(value) ?? 0) !== 0) })).filter(({ tiles }) => tiles.length > 0);

        return { opening: { currencies, figures: { title: each.title, tiles: currencies.flatMap(({ tiles }) => tiles) } }, rest: blocks };
    }
    const head = full.filter(({ kind }) => kind !== 'said')[0] ?? null;

    // Rows, or a way, that come first are what the page is about: they open it, and what asks for somebody stands beside them.
    const register = full.find(({ key }) => key === hint.register) ?? (hint.register === undefined && single === null && head !== figures ? head : null);
    if (register !== null) {
        if (register.kind === 'funnel') return { opening: { register, needs, stands: null, drawing: { kind: 'funnel', block: register, isWhole: true } }, rest: blocks.filter((block) => block !== register && block !== needs) };
        const asked = register.kind === 'beside' ? firstQuestionOf(register) : null;
        if (asked !== null) return { opening: { register, needs, stands: null, drawing: { kind: 'figures', title: asked.title, tiles: asked.tiles } }, rest: blocks.filter((block) => block !== needs) };
        // Things that come on a day are laid along the days, and the first of them is what the view is about.
        const days = register.kind === 'table' && hint.days ? register.rows.filter(({ cells }) => cells[hint.days]) : [];
        if (days.length > 1) return { opening: { register, needs, stands: null, drawing: null, days: days.map(({ key, cells }) => ({ key, title: cells[register.columns[0].key], day: cells[hint.days] })).sort((one, other) => one.day.localeCompare(other.day)) }, rest: blocks.filter((block) => block !== needs) };
        const stands = register.kind === 'table' ? standsOf(register) : null;
        const drawn = register.kind === 'table' && barsOfTable(register, { by: hint.by, most: 6 }) ? { kind: 'table', block: register, by: hint.by ?? null, most: 6 } : null;
        if (register.kind !== 'table' || register.rows.length < 3 || READ_ONE_BY_ONE.includes(`${view}/${register.key}`) || (stands === null && drawn === null && !hint.isCounted)) return { opening: null, rest: blocks };

        return { opening: { register, needs, asks: full.find(({ key }) => key === hint.asks) ?? null, stands, drawing: stands ? null : drawn, isCounted: hint.isCounted ?? (stands !== null || drawn === null || (register.all ?? register.rows.length) > 9) }, rest: blocks.filter((block) => block !== needs) };
    }
    if (figures === null) return { opening: null, rest: blocks };

    const others = full.filter((block) => block !== figures && block !== needs);
    const { tiles } = figures;
    if (!tiles.some(({ value }) => isKnown(value))) {
        const ways = full.find(({ kind }) => kind === 'leads') ?? null;

        return { opening: { isUnknown: true, figures, needs, ways: needs ? null : ways }, rest: blocks.filter((block) => block !== figures && block !== needs && (needs !== null || block !== ways)) };
    }

    const currencies = byCurrency(tiles);
    if (currencies !== null) return { opening: { currencies, figures }, rest: blocks.filter((block) => block !== figures) };

    let lead = tiles.find(({ key }) => key === hint.lead) ?? tiles.find(({ value }) => isAvailable(value) && placeOf(value) !== 0) ?? tiles.find(({ value }) => isAvailable(value)) ?? tiles.find(({ value }) => isKnown(value));
    const drawing = drawingOf(lead, tiles, others, hint.drawn);
    // Steps end in the figure they were taken for: that one leads, and it is not told twice.
    let left = tiles.filter((tile) => tile !== lead);
    if (drawing?.kind === 'steps' && !tiles.some((tile) => tile === lead && placeOf(tile.value) === placeOf(drawing.block.to.value))) {
        const { to } = drawing.block;
        lead = { key: 'left', title: to.title, value: to.value, course: [], link: to.link ?? null };
        left = tiles.filter(({ value }) => placeOf(value) !== placeOf(to.value));
    }
    const signal = needs ? null : left.find(({ key }) => key === hint.signal) ?? (left.find(isSignal)) ?? null;
    left = left.filter((tile) => tile !== signal);

    const taken = [];
    const beside = [];
    const wanted = needs || signal ? 2 : 3;
    for (const tile of [...left.filter(({ key }) => hint.beside?.includes(key)), ...left.filter(({ key }) => !hint.beside?.includes(key))]) {
        if (beside.length === wanted) break;
        if (!isKnown(tile.value) || placeOf(tile.value) === 0) continue;
        const hue = hueOfFigure(tile.key, taken);
        taken.push(hue);
        beside.push({ ...tile, hue });
    }
    const placed = beside.map(({ key }) => key);

    return {
        opening: { isUnknown: false, figures, lead, drawing, needs, signal, beside, strip: left.filter(({ key }) => !placed.includes(key)) },
        // The bars of a table are its picture, and its rows are read under it; of a way through steps only the ways are left to tell.
        rest: blocks.filter((block) => block !== figures && block !== needs && !(drawing?.isWhole && block === drawing.block)).map((block) => (drawing?.kind === 'paths' && block === drawing.block ? { ...block, isDrawn: true } : block)),
    };
}

/** Rows of a list that are read across, two to a row where both are short, and in the order they were given. */
export const SHORT_AT_MOST = 6;
export const isShort = (block) => block.kind === 'said'
    || (block.kind === 'figures' && block.tiles.length <= 4)
    || (['bars', 'shares'].includes(block.kind) && (block.bars ?? block.parts).length <= 8)
    || (block.kind === 'table' && (block.pages ?? 1) <= 1 && block.rows.length <= SHORT_AT_MOST && block.columns.length <= 5);

/** @returns {object[][]} each row of the answer: one part, or two that are short. */
export function inRows(blocks) {
    const rows = [];
    for (let at = 0; at < blocks.length; at += 1) {
        const [here, next] = [blocks[at], blocks[at + 1]];
        if (next !== undefined && isShort(here) && isShort(next)) {
            rows.push([here, next]);
            at += 1;
        } else rows.push([here]);
    }

    return rows;
}
