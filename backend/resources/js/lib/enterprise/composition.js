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
import { alongOf, amongOf, countOf, cutOf, sumOf, turnOf } from './drawings.js';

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
export function barsOfTable(block, { by = null, most = 8, isRanked = false, says = null } = {}) {
    if (block.kind !== 'table') return null;
    const column = block.columns.find(({ key }) => key === by) ?? block.columns.find(({ type, is_main: isMain }) => type === 'figure' && isMain) ?? block.columns.find(({ type }) => type === 'figure');
    if (!column) return null;
    // Largest first, where all of the rows are here to be put in that order.
    const rows = (isRanked && block.pages <= 1 ? [...block.rows].filter(({ cells }) => placeOf(cells[column.key]) !== null).sort((one, other) => placeOf(other.cells[column.key]) - placeOf(one.cells[column.key])) : block.rows).slice(0, most);
    const values = rows.map(({ cells }) => cells[column.key] ?? null).filter((one) => placeOf(one) !== null);
    if (values.length < 2 || values.some((one) => !isAlike(one, values[0])) || new Set(values.map(placeOf)).size === 1) return null;
    const names = namesOf(block, rows);

    return { measure: column.title, bars: rows.map((row, at) => ({ key: row.key, title: names[at], value: row.cells[column.key] ?? { state: 'unavailable', value: null }, link: row.link, beside: null, says: says ? row.cells[says] ?? null : null })) };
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
const isHere = (block) => (block.pages ?? 1) <= 1 && block.rows.length >= (block.all ?? 0);
const saidAs = (cell, ending) => `${cell?.said?.key ?? ''}`.endsWith(`.${ending}`);

/** The column rows are told apart by: the first, unless all of them have the same words there. */
const namedBy = (block, rows) => (rows.length < 2 ? block.columns[0].key : block.columns.find(({ type, key }) => ['words', 'state'].includes(type) && new Set(rows.map(({ cells }) => JSON.stringify(cells[key] ?? null))).size > 1)?.key ?? block.columns[0].key);

/** Beyond so many columns a row is no line of words: it is named on the lime, and read in its table. */
const TOLD_AT_MOST = 7;

/**
 * The rows of a table that wait for somebody, for the block of lime: all of them, those of one state or those of one tone. Where
 * the block tells the whole table, the table has nothing left to say and does not stand under it again.
 */
export function askedOf(blocks, { of, said = null, tone = null, says = null, name = null } = {}) {
    const block = blocks.find(({ key, kind }) => key === of && kind === 'table');
    if (!block || block.rows.length === 0) return null;
    const fits = ({ cells }) => (said === null && tone === null) || block.columns.some(({ key, type }) => type === 'state' && ((said !== null && saidAs(cells[key], said)) || (tone !== null && cells[key]?.tone === tone)));
    const rows = block.rows.filter((row) => fits(row) || (tone !== null && row.tone === tone));

    return rows.length === 0 ? null : { key: block.key, kind: 'rows', title: block.title, name: name ?? namedBy(block, rows), columns: block.columns, says: block.says, beside: says, rows, isWhole: rows.length === block.rows.length && isHere(block) && rows.length <= 8 && block.columns.length <= TOLD_AT_MOST && Object.keys(block.sums ?? {}).length === 0 };
}

/** Things by the group they are of, each on its way to how it stands: only where all of them are here and few enough to be told apart. */
export function wovenOf(block, { by, state }) {
    if (!block || !isHere(block) || block.rows.length < 3 || block.rows.length > 30 || block.rows.some(({ cells }) => !cells[state])) return null;
    const own = block.columns[0].key;
    const [groups, states] = [new Map(), new Map()];
    for (const row of block.rows) {
        const [group, cell] = [JSON.stringify(row.cells[by] ?? null), row.cells[state]];
        const key = JSON.stringify(cell.said);
        states.set(key, { key, said: cell.said, tone: cell.tone ?? null });
        groups.set(group, { key: group, title: row.cells[by] ?? null, rows: [...(groups.get(group)?.rows ?? []), { key: row.key, title: row.cells[own], state: key, link: row.link }] });
    }

    return states.size < 2 ? null : { groups: [...groups.values()], states: [...states.values()] };
}

/**
 * Rows of a table as bands of parts, `parts` being the columns: out of a hundred, or as many as there are. Only where the parts of
 * no row come to more than its whole (or, of a hundred, to anything else), so that a band never says more than the server did; a part nobody knows is named and has no length.
 * Rows of different currencies have no whole (`isOwn`): each band is then as long as the others and shows only how it is divided.
 */
export function bandsOf(block, { parts, whole = null, share = null, note = null, isOwn = false }) {
    if (!block || !isHere(block) || block.rows.length === 0) return null;
    const columns = [...parts, ...(share ? [share] : [])].map((key) => block.columns.find((one) => one.key === key)).filter(Boolean);
    if (columns.length < 2) return null;
    const names = namesOf(block, block.rows);
    const rows = block.rows.map(({ key, link, cells }, at) => ({ key, link, title: names[at], whole: cells[whole] ?? null, note: cells[note] ?? null, sum: columns.reduce((all, one) => all + (placeOf(cells[one.key]) ?? 0), 0), parts: columns.map((one) => ({ key: one.key, title: one.title, value: cells[one.key] ?? null })) }));
    const comes = ({ sum, whole: all, parts: of }) => of.every(({ value }) => (placeOf(value) ?? 0) >= 0) && (isOwn ? sum > 0 : share ? Math.abs(sum - 100) <= 0.5 : placeOf(all) !== null && sum <= placeOf(all));

    return rows.every(comes) ? { rows, isOfHundred: share !== null, isOwn } : null;
}

/** Rows that take from the one amount among them and leave what another figure says, as steps from the one to the other. */
export function stepsOfTable(block, { by, to }) {
    if (!block || !to || !isHere(block)) return null;
    const column = block.columns.find(({ key }) => key === by);
    const [name, rows] = [block.columns[0].key, block.rows];
    const above = rows.filter(({ cells }) => placeOf(cells[by]) > 0);
    if (!column || above.length !== 1 || rows.length < 3 || rows.some(({ cells }) => placeOf(cells[by]) === null || !isAlike(cells[by], to.value))) return null;
    const own = { key: block.key, kind: 'steps', title: block.title, says: block.says, from: { title: above[0].cells[name], value: above[0].cells[by], link: above[0].link ?? null }, steps: rows.filter((row) => row !== above[0]).map(({ key, link, cells }) => ({ key, title: cells[name], value: cells[by], share: null, link: link ?? null })), to: { title: to.title, value: to.value, share: null, link: to.link ?? null } };

    return comesOut(own) ? own : null;
}

/** Things of a table by two of its measures: what each took against what it brought. Null where fewer than three have both. */
export function pointsOf(block, { across, up }) {
    const [one, other] = [across, up].map((name) => block.columns.find(({ key }) => key === name));
    if (!one || !other) return null;
    const both = block.rows.filter(({ cells }) => placeOf(cells[across]) !== null && placeOf(cells[up]) !== null);
    if (both.length < 3 || both.some(({ cells }) => !isAlike(cells[across], both[0].cells[across]) || !isAlike(cells[up], both[0].cells[up]))) return null;

    return { across: { ...one, value: both[0].cells[across] }, up: { ...other, value: both[0].cells[up] }, points: block.rows.slice(0, 25).map(({ key, link, cells }) => ({ key, link, title: cells[block.columns[0].key], across: cells[across] ?? null, up: cells[up] ?? null })) };
}

/** Whether every column but the first two is empty in every row: what a picture of the two leaves out is then nothing. */
const saysNoMore = (block, keys) => block.columns.every(({ key }) => keys.includes(key) || block.rows.every(({ cells }) => cells[key] == null || ('state' in Object(cells[key]) && !isKnown(cells[key]))));

/** Rows by their name, and where several share it which of them each is, in the order of the whole table. */
const apart = (block, rows) => { const names = namesOf(block, block.rows), nameOf = (one) => JSON.stringify(one); return rows.map((row) => { const at = block.rows.indexOf(row), like = names.flatMap((one, i) => (nameOf(one) === nameOf(names[at]) ? [i] : [])); return { key: row.key, title: names[at], link: row.link, place: like.length > 1 ? { n: like.indexOf(at) + 1, of: like.length } : null }; }); };

/** The drawings a view asks for by name. Each gives nothing where what the server sent does not bear it, and the view is then drawn as any other. */
const NAMED = {
    weave: (want, { blocks }) => { const woven = wovenOf(blocks.find(({ key }) => key === want.of), want); return woven && { kind: 'weave', ...woven, told: want.tiles ?? [] }; },
    /** The same money under the names it takes in time, each with what it cost and what is left: one lane for each, on one scale. */
    worth: (want, { tiles, blocks }) => {
        const block = blocks.find(({ key }) => key === want.of);
        const rows = block?.rows.map(({ key, cells }) => ({ key, title: cells.word, amount: cells.amount ?? null, cost: cells.cost ?? null, net: cells.net ?? null, count: cells.improvements ?? null, says: tiles.find((tile) => key === `word-${tile.key}`)?.says ?? null, word: key.replace(/^word-/, '') })) ?? [];
        const known = rows.filter(({ amount }) => isKnown(amount));
        const isOneMoney = known.every(({ amount, cost, net }) => [cost, net].every((one) => !isKnown(one) || one.currency === amount.currency) && amount.currency === known[0].amount.currency);

        return known.length > 0 && isOneMoney && rows.length === tiles.length && rows.every(({ word }) => tiles.some(({ key }) => key === word)) ? { kind: 'worth', block, rows, isWhole: true, told: tiles.map(({ key }) => key) } : null;
    },
    rose: (want, { blocks }) => { const block = blocks.find(({ key }) => key === want.of); return block && block.rows.filter(({ cells }) => placeOf(cells.value) !== null).length > 1 ? { kind: 'rose', block, told: [] } : null; },
    /** How the rows of a table stand, beside a figure that is about all of them. */
    stands: (want, { blocks }) => { const block = blocks.find(({ key }) => key === want.of); const stands = block ? standsOf(block) : null; return stands && stands.length > 1 ? { kind: 'stands', title: block.title, stands: stands.map(({ said, tone, rows }, at) => ({ key: String(at), title: said, tone, rows: apart(block, rows) })), told: [] } : null; },
    bands: (want, { blocks }) => { const block = blocks.find(({ key }) => key === want.of); const bands = block?.kind === 'table' ? bandsOf(block, want) : null; return bands && { kind: 'bands', block, title: block.title, ...bands, isNamed: true, told: [] }; },
    cut: cutOf, sum: sumOf, along: alongOf, count: countOf,
    among: (want, { blocks, lead, tiles }) => {
        if (want.within) return amongOf(want, { lead, tiles });
        const tile = want.tile ? tiles.find(({ key }) => key === want.tile) : null;
        const [count, of] = want.tile ? [placeOf(tile?.value), placeOf(lead?.value)] : [placeOf(lead?.value), blocks.find(({ key }) => key === want.of)?.all ?? null];

        return count !== null && of !== null && count > 0 && count <= of ? { kind: 'among', tile: tile ?? lead, whole: want.tile ? lead.title : blocks.find(({ key }) => key === want.of).title, count, of, told: tile ? [tile.key] : [], also: tile ? [{ ...tile, says: null }] : [] } : null;
    },
    of: (want, { lead, tiles }) => { const drawn = tiles.filter(({ key, value }) => want.tiles.includes(key) && placeOf(value) !== null); return placeOf(lead?.value) > 0 && drawn.length > 1 ? { kind: 'figures', tiles: drawn, of: lead.value, told: drawn.map(({ key }) => key) } : null; },
    parts: (want, { tiles }) => { const drawn = tiles.filter(({ key }) => want.tiles.includes(key)); return drawn.length === want.tiles.length && drawn.every(({ value }) => placeOf(value) !== null) && drawn.filter(({ value }) => placeOf(value) > 0).length > 1 ? { kind: 'parts', tiles: want.tiles.map((name) => drawn.find(({ key }) => key === name)), told: want.tiles } : null; },
    targets: (want, { blocks }) => { const block = blocks.find(({ key }) => key === want.of); const reached = block?.rows.filter(({ cells }) => placeOf(cells[want.now]) !== null && placeOf(cells[want.goal]) > (placeOf(cells[want.from]) ?? 0) && placeOf(cells[want.now]) >= 0 && isAlike(cells[want.now], cells[want.goal])) ?? []; return reached.length > 1 ? { kind: 'targets', block, rows: reached.slice(0, want.most ?? 12).map(({ key, link, tone, cells }) => ({ key, link, tone: tone ?? null, title: cells[block.columns[0].key], now: cells[want.now], goal: cells[want.goal], from: cells[want.from] ?? null, soon: cells[want.soon] ?? null })), isPast: want.isPast === true, told: [] } : null; },
    steps: (want, { blocks, tiles, lead }) => { const block = blocks.find(({ key }) => key === want.of); const made = stepsOfTable(block, { by: want.by, to: [lead, ...tiles].find((one) => one?.key === want.to) }); return made && { kind: 'steps', block: made, told: [], takes: saysNoMore(block, [block.columns[0].key, want.by]) ? [want.of] : [] }; },
    way: (want, { blocks }) => { const ways = want.of.map((name) => blocks.find(({ key, kind }) => key === name && kind === 'funnel')).filter(Boolean); return ways.length > 0 ? { kind: 'way', ways, told: [], takes: ways.map(({ key }) => key) } : null; },
};

/** What the figure that leads is drawn from, or null where nothing here makes it up. A part that is no more than named is not taken for it by chance. */
function drawingOf(lead, tiles, blocks, hint) {
    const named = hint && typeof hint === 'object' && hint.kind ? NAMED[hint.kind](hint, { lead, tiles, blocks }) : null;
    if (named) return named;
    const wanted = hint && typeof hint === 'object' ? hint.table ?? hint.other : hint;
    const more = hint && typeof hint === 'object' && hint.table ? { by: hint.by, most: hint.most ?? 8, isRanked: true, says: hint.says ?? null, isOfHundred: hint.isOfHundred ?? false } : {};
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
    if (own?.kind === 'table') return barsOfTable(own, more) === null ? null : { kind: 'table', block: own, ...more };
    if (!lead) return null;
    if (lead.course?.filter((value) => value !== null).length > 2) return { kind: 'days' };
    const beside = tiles.filter(({ value }) => (isRange(value) ? wanted === 'figures' : placeOf(value) !== null && placeOf(value) >= 0) && isAlike(value, lead.value));
    if (beside.length > (wanted === 'figures' ? 1 : 2) && beside.filter(({ value }) => isRange(value) || placeOf(value) > 0).length > 1) return { kind: 'figures', tiles: beside.slice(0, 6), told: beside.slice(0, 6).map(({ key }) => key) };
    if (unitOf(lead.value) === 'percent' && placeOf(lead.value) >= 0 && placeOf(lead.value) <= 100) return { kind: 'percent' };
    if (unitOf(lead.value) === 'count' && placeOf(lead.value) > 0) return { kind: 'dots' };

    return null;
}

/** A figure that says somebody is needed: a number of things of which fewer is better. */
const WAITS = /late|wrong|to_do|below|critical|bad|conflict|expired|left_over|without|waiting|^open$/;
const isSignal = ({ key, value, is_more_better: isMoreBetter }) => isMoreBetter === false && WAITS.test(key) && unitOf(value) === 'count' && placeOf(value) > 0;

/** The same figures told in several currencies, by currency: never on one scale and never one of them for all. Null where there is one. */
export function byCurrency(tiles) {
    if (tiles.length < 2 || tiles.some(({ value }) => !value?.currency)) return null;
    const all = tiles.reduce((map, tile) => map.set(tile.value.currency, [...(map.get(tile.value.currency) ?? []), tile]), new Map());
    const sizes = new Set([...all.values()].map(({ length }) => length));

    return all.size > 1 && sizes.size === 1 && [...sizes][0] <= 2 ? [...all].map(([currency, of]) => ({ currency, tiles: of })) : null;
}

const isNobody = (cell) => cell === null || cell === undefined || (cell.text ?? cell) === '-';

/**
 * A column of names that names nobody in any row is one nobody knows, and is said so once. Where it is the first, the next words are
 * what the rows are read by.
 */
export function byWhatTellsThemApart(block) {
    if (block.kind !== 'table' || block.rows.length < 2) return block;
    const none = block.columns.filter(({ key, type }) => type === 'words' && block.rows.every(({ cells }) => isNobody(cells[key]))).map(({ key }) => key);
    const name = none.includes(block.columns[0].key) ? block.columns.find(({ key, type }) => type === 'words' && !none.includes(key)) : block.columns[0];
    if (none.length === 0 || name === undefined) return block;

    return { ...block, columns: [name, ...block.columns.filter((column) => column !== name)], rows: block.rows.map((row) => ({ ...row, cells: { ...row.cells, ...Object.fromEntries(none.map((key) => [key, null])) } })) };
}

/**
 * @param {object[]} whole the parts of a view, as the server gives them.
 * @param {string} view its key.
 * @returns {{ opening: object|null, rest: object[] }}
 */
/** Several figures of which every one that is known is nought. */
export const areNought = (tiles) => { const there = tiles.filter(({ value }) => isKnown(value)); return there.length > 1 && there.every(({ value }) => placeOf(value) === 0); };

/** As many things noticed can be said large beside each other; more of them are rows. */
const FEW_IDEAS = 4;

export function composed(whole, view) {
    const given = whole.map(byWhatTellsThemApart);
    const hint = OPENINGS[view] ?? {};
    const isLast = (block) => hint.last?.includes(block.key) && (block.kind === 'said' || block.rows?.length === 1);
    const blocks = hint.last ? [...given.filter((block) => !isLast(block)), ...given.filter(isLast)] : given;
    const full = blocks.filter((block) => !holdsNothing(block));
    const asked = hint.waits ? askedOf(full, hint.waits) : null;
    const speaks = full.find((block) => block.kind === 'said' && block.key === hint.needs) ?? null;
    /** Of sentences on how a figure is to be read, those that want somebody stand on the lime and the others stay where they were. */
    const wanting = speaks?.sentences.filter(({ tone }) => WANTS.includes(tone)) ?? [];
    if (wanting.length > 0 && wanting.length < speaks.sentences.length) {
        const rest = { ...speaks, sentences: speaks.sentences.filter((one) => !wanting.includes(one)) };

        return composed(blocks.flatMap((block) => (block === speaks ? [{ ...speaks, says: null, sentences: wanting }, { ...rest, key: `${speaks.key} rest` }] : [block])), view);
    }
    const hinted = asked ?? full.find((block) => block.kind === 'said' && (!READINGS.includes(block.key) || block.key === hint.needs) && block.sentences.some(({ tone }) => WANTS.includes(tone))) ?? null;
    const told = full.find(({ kind }) => kind === 'figures')?.tiles ?? [];
    /** Where most of the figures are not known yet, the step that would make them known is what the page is there for. */
    const isBeginning = told.some(({ value }) => isKnown(value)) && told.filter(({ value }) => isKnown(value)).length * 2 < told.length;
    const needs = hinted ?? (isBeginning ? full.find(({ kind, key }) => kind === 'leads' && key === 'begin') ?? null : null);
    /** What the block of lime tells whole does not stand under it again. */
    const isTold = (block) => block === needs || (asked?.isWhole === true && block.key === asked.key);
    const single = full.find(({ key, rows }) => key === hint.row && rows?.length === 1) ?? null;
    const figures = single ? figuresOfRow(single, single.rows[0]) : full.find(({ kind }) => kind === 'figures') ?? null;
    const each = full.find(({ key, rows }) => key === hint.currencies && rows?.length > 1) ?? null;
    if (each !== null) {
        const currencies = each.rows.map((row) => ({ currency: row.key, title: row.cells[each.columns[0].key], tiles: figuresOfRow(each, row, hint.of).tiles.filter(({ value }) => (placeOf(value) ?? 0) !== 0) })).filter(({ tiles }) => tiles.length > 0);

        return { opening: { currencies, figures: { title: each.title, tiles: currencies.flatMap(({ tiles }) => tiles) }, needs: null }, rest: blocks };
    }
    const head = full.filter(({ kind }) => kind !== 'said')[0] ?? null;

    // Rows, or a way, that come first are what the page is about: they open it, and what asks for somebody stands beside them.
    const register = full.find(({ key }) => key === hint.register) ?? (hint.register === undefined && !hint.isFigures && single === null && head !== figures ? head : null);
    if (register !== null) {
        if (register.kind === 'funnel') return { opening: { register, needs, stands: null, drawing: { kind: 'funnel', block: register, isWhole: true } }, rest: blocks.filter((block) => block !== register && !isTold(block)) };
        const bands = hint.bands ? bandsOf(full.find(({ key }) => key === hint.bands.of), hint.bands) : null;
        if (bands !== null) {
            const block = full.find(({ key }) => key === hint.bands.of);
            const isAll = saysNoMore(block, [block.columns[0].key, ...hint.bands.parts, ...(hint.bands.also ?? []), hint.bands.whole, hint.bands.share, hint.bands.note]);

            return { opening: { register: block, needs, asks: full.find(({ key }) => key === hint.asks) ?? null, says: hint.says ?? [], stands: null, isCounted: false, drawing: { kind: 'bands', block, ...bands, isWhole: isAll } }, rest: blocks.filter((one) => !isTold(one) && !(isAll && one === block)) };
        }
        // Rows that are held against what they allow, or laid along their days, open the page as that picture.
        const picture = register.kind === 'table' && hint.drawn?.kind ? NAMED[hint.drawn.kind](hint.drawn, { lead: null, tiles: [], blocks: full }) : null;
        if (picture !== null) return { opening: { register, needs, asks: full.find(({ key }) => key === hint.asks) ?? null, says: hint.says ?? [], stands: null, isCounted: hint.isCounted === true, drawing: picture }, rest: blocks.filter((block) => !isTold(block) && !(picture.isWhole && block === picture.block)).map((block) => (block === register ? { ...block, isDrawn: true } : block)) };
        const question = register.kind === 'beside' ? firstQuestionOf(register) : null;
        if (question !== null) return { opening: { register, needs, stands: null, drawing: { kind: 'figures', title: question.title, tiles: question.tiles } }, rest: blocks.filter((block) => !isTold(block)) };
        // Things that come on a day are laid along the days, and the first of them is what the view is about.
        const days = register.kind === 'table' && hint.days ? register.rows.filter(({ cells }) => cells[hint.days]) : [];
        if (days.length > 1) return { opening: { register, needs, stands: null, first: hint.isFirst ? register.rows[0] : null, says: hint.says ?? [], drawing: null, days: days.map(({ key, cells }) => ({ key, title: cells[register.columns[0].key], day: cells[hint.days] })).sort((one, other) => one.day.localeCompare(other.day)) }, rest: blocks.filter((block) => !isTold(block)) };
        const points = hint.points && register.kind === 'table' ? pointsOf(register, hint.points) : null;
        if (points !== null) return { opening: { register, needs, stands: null, isCounted: false, drawing: { kind: 'points', block: register, ...points } }, rest: blocks.filter((block) => !isTold(block)).map((block) => (block === register ? { ...block, isDrawn: true } : block)) };
        const stands = register.kind === 'table' ? standsOf(register) : null;
        const drawn = register.kind === 'table' && barsOfTable(register, { by: hint.by, most: 6 }) ? { kind: 'table', block: register, by: hint.by ?? null, most: 6 } : null;
        if (register.kind !== 'table' || register.rows.length < 3 || READ_ONE_BY_ONE.includes(`${view}/${register.key}`) || hint.isChosenFrom || (stands === null && drawn === null && !hint.isCounted)) return { opening: null, rest: blocks };

        return { opening: { register, needs, asks: full.find(({ key }) => key === hint.asks) ?? null, stands, drawing: stands ? null : drawn, first: hint.isFirst && drawn !== null ? register.rows[0] : null, isCounted: hint.isFirst ? false : hint.isCounted ?? (stands !== null || drawn === null || (register.all ?? register.rows.length) > 9) }, rest: blocks.filter((block) => !isTold(block)).map((block) => (stands === null && drawn !== null && block === register ? { ...block, isDrawn: true } : block)) };
    }
    if (figures === null) return { opening: null, rest: blocks };

    const others = full.filter((block) => block !== figures && (block !== needs || block.kind === 'rows'));
    const { tiles } = figures;
    if (!tiles.some(({ value }) => isKnown(value))) {
        const ways = full.find(({ kind }) => kind === 'leads') ?? null;

        return { opening: { isUnknown: true, figures, needs, ways: needs ? null : ways }, rest: blocks.filter((block) => block !== figures && !isTold(block) && (needs !== null || block !== ways)) };
    }

    // Figures that are all nought are named in one line: what has rows leads over them, and where nothing has any the page says so once.
    if (areNought(tiles) && single === null) {
        const filled = others.filter(({ kind }) => !['said', 'leads'].includes(kind));
        const line = { ...figures, kind: 'noughts' };
        const after = blocks.filter((block) => block !== figures && (filled.length > 0 || !holdsNothing(block)));
        const [first] = needs && !filled.includes(needs) ? after.filter(({ key }) => key === needs.key) : filled;
        // One sentence that asks nothing of anybody is said with them, and has no piece of its own under them.
        const says = after.filter(({ kind, sentences }) => kind === 'said' && sentences.length === 1 && !WANTS.includes(sentences[0].tone));
        if (filled.length === 0) return { opening: { isNought: true, figures, says: says.map(({ sentences }) => sentences[0].said) }, rest: after.filter((block) => !says.includes(block)) };

        // A few things noticed and nothing begun yet: each is said large with the act that begins it, over the way they would go.
        if (first?.kind === 'table' && first.key === hint.asks && isHere(first) && first.rows.length <= FEW_IDEAS) return { opening: { ideas: first, figures }, rest: after.filter((block) => block !== first) };

        return { opening: null, rest: [first, line, ...after.filter((block) => block !== first)] };
    }

    const currencies = byCurrency(tiles);
    if (currencies !== null) return { opening: { currencies, figures, needs: asked, isApart: hint.isApart === true }, rest: blocks.filter((block) => block !== figures && !(asked?.isWhole && block.key === asked.key)) };

    let lead = tiles.find(({ key }) => key === hint.lead) ?? tiles.find(({ value }) => isAvailable(value) && placeOf(value) !== 0) ?? tiles.find(({ value }) => isAvailable(value)) ?? tiles.find(({ value }) => isKnown(value));
    const drawn = drawingOf(lead, tiles, others, hint.drawn);
    /** A line of what is to come begins at what there is today, where the server says it. */
    const start = drawn?.kind === 'course' ? tiles.find(({ key, value }) => key === hint.begins && isAvailable(value)) ?? null : null;
    const drawing = start === null ? drawn : { ...drawn, begins: start };
    const drawnTiles = drawing?.told ?? [];
    // Steps end in the figure they were taken for: that one leads, and it is not told twice.
    let left = tiles.filter((tile) => tile !== lead);
    if (drawing?.kind === 'steps' && !tiles.some((tile) => tile === lead && placeOf(tile.value) === placeOf(drawing.block.to.value))) {
        const { to } = drawing.block;
        lead = { key: 'left', title: to.title, value: to.value, course: [], link: to.link ?? null };
        left = tiles.filter(({ value }) => placeOf(value) !== placeOf(to.value));
    }
    // Nought asks for nobody, and neither does what nobody knows: both are told among the others.
    const named = left.find(({ key, value }) => key === hint.signal && isKnown(value) && placeOf(value) !== 0) ?? null;
    const signal = needs ? null : named ?? left.find(isSignal) ?? null;
    /** The figure of what waits stands with its first rows, or with the sentence that is said of it. */
    const figure = needs !== null && (asked !== null || needs.key === hint.needs) && named !== null && isKnown(named.value) && placeOf(named.value) !== 0 ? named : null;
    // A figure stands once in a window: one that is drawn, with its name and its note, has no block of its own beside the picture.
    const turn = hint.turn ? turnOf(hint.turn, tiles) : null;
    const inTurn = turn ? [turn.to, ...turn.plus, ...turn.less] : [];
    /** A figure that lies within another one of the page is drawn in its block, and has none of its own. */
    const within = Object.entries(hint.within ?? {}).map(([part, of]) => ({ part: left.find(({ key }) => key === part), of: left.find(({ key }) => key === of) })).filter(({ part, of }) => part && of && isAlike(part.value, of.value) && placeOf(part.value) >= 0 && placeOf(part.value) <= placeOf(of.value) && placeOf(of.value) > 0);
    left = left.filter((tile) => !within.some(({ part }) => part === tile)).map((tile) => { const own = within.find(({ of }) => of === tile); return own ? { ...tile, part: { tile: own.part, share: (placeOf(own.part.value) / placeOf(tile.value)) * 100 } } : tile; });
    left = left.filter((tile) => !inTurn.includes(tile) && tile !== signal && tile !== figure && !(drawnTiles.includes(tile.key) && !(drawing.kind === 'weave' && placeOf(tile.value) === 0)));

    const taken = [];
    const beside = [];
    /** Money that falls is a tall picture: one block stands beside it, and what is left to say stands under that one in a strip. */
    const wanted = needs || signal ? 2 : drawing?.kind === 'steps' && wayOf(drawing.block) === 'falls' && left.length > 3 ? 1 : 3;
    for (const tile of [...left.filter(({ key }) => hint.beside?.includes(key)), ...left.filter(({ key }) => !hint.beside?.includes(key))]) {
        if (beside.length === wanted) break;
        if (!isKnown(tile.value) || placeOf(tile.value) === 0 || hint.quiet?.includes(tile.key)) continue;
        const hue = hint.hues?.[tile.key] ?? hueOfFigure(tile.key, taken);
        taken.push(hue);
        beside.push({ ...tile, hue });
    }
    const placed = beside.map(({ key }) => key);

    return {
        opening: { isUnknown: false, figures, lead, drawing, needs, figure, signal, turn, beside, strip: left.filter(({ key }) => !placed.includes(key)) },
        // The bars of a table are its picture, and its rows are read under it; of a way through steps only the ways are left to tell.
        rest: blocks.filter((block) => block !== figures && !isTold(block) && !drawing?.takes?.includes(block.key) && !(drawing?.isWhole && block === drawing.block)).map((block) => (['paths', 'table'].includes(drawing?.kind) && block === drawing.block ? { ...block, isDrawn: true } : block)),
    };
}

/** Rows of a list that are read across, two to a row where both are short, and in the order they were given. */
export const SHORT_AT_MOST = 6;
export const isShort = (block) => block.kind === 'said'
    || (block.kind === 'table' && (block.pages ?? 1) <= 1 && block.rows.length === 1)
    || (block.kind === 'figures' && block.tiles.length <= 4)
    || (['bars', 'shares'].includes(block.kind) && (block.bars ?? block.parts).length <= 8)
    || (block.kind === 'table' && (block.pages ?? 1) <= 1 && block.rows.length <= SHORT_AT_MOST && block.columns.length <= 5);

/** A sentence or two have a line of their own: beside a table they would leave the most of their piece empty. */
const isTall = (block) => block.kind !== 'said' || block.sentences.length > 2;

/** @returns {object[][]} each row of the answer: one part, or two that are short. */
export function inRows(blocks) {
    const rows = [];
    for (let at = 0; at < blocks.length; at += 1) {
        const [here, next] = [blocks[at], blocks[at + 1]];
        if (next !== undefined && isShort(here) && isShort(next) && isTall(here) === isTall(next)) {
            rows.push([here, next]);
            at += 1;
        } else rows.push([here]);
    }

    return rows;
}
