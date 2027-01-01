/*
 * What a figure is made of where the server tells it in another part of the same answer: the parts of one row, amounts that are
 * taken together, things that come on a day, budgets against what they allow. Each is drawn only where it holds: parts that do not
 * come to their whole, or amounts of two currencies, are no picture, and the view is then drawn as any other.
 */
import { dayOn } from '../format.js';
import { comesOut, isAlike, isKnown } from './composition.js';
import { placeOf } from './figures.js';

const partOf = (blocks, key) => blocks.find((block) => block.key === key) ?? null;
const isHere = (block) => (block.pages ?? 1) <= 1 && block.rows.length >= (block.all ?? 0);
const isOne = (block) => block.kind === 'table' && block.rows.length === 1 && isHere(block);
const tileOf = (tiles, key) => tiles.find((tile) => tile.key === key) ?? null;
const turned = (metric) => ({ ...metric, value: String(metric.value).startsWith('-') ? String(metric.value).slice(1) : `-${metric.value}` });

/** The figures of a single row, or bars that count each thing once, as the parts of the figure they come to. */
export function cutOf({ of, whole = null, by = null }, { lead, tiles, blocks }) {
    const block = partOf(blocks, of);
    const counted = whole ? partOf(blocks, whole) : null;
    const all = counted?.kind === 'table' ? { title: counted.title, value: { state: 'ok', value: counted.all ?? counted.rows.length } } : whole ? tileOf(tiles, whole) : lead;
    if (!block || !all || !(['bars', 'figures'].includes(block.kind) || (by ? isHere(block) : isOne(block)))) return null;
    const parts = ['bars', 'figures'].includes(block.kind)
        ? (block.bars ?? block.tiles).map(({ key, title, value, link = null }) => ({ key, title, value, link }))
        : by ? block.rows.map(({ key, link = null, cells }) => ({ key, title: cells[block.columns[0].key], value: cells[by], link }))
        : block.columns.filter(({ type }) => type === 'figure').map(({ key, title }) => ({ key, title, value: block.rows[0].cells[key], link: null }));
    if (parts.some(({ value }) => placeOf(value) === null || placeOf(value) < 0 || !isAlike(value, all.value)) || parts.filter(({ value }) => placeOf(value) > 0).length < 2) return null;
    const sum = parts.reduce((so, { value }) => so + placeOf(value), 0);

    return Math.abs(sum - placeOf(all.value)) > 0.01 + placeOf(all.value) * 0.0005 ? null : { kind: 'cut', title: block.title, block, parts, isWhole: by === null, isRanked: by !== null, told: [] };
}

/**
 * Amounts that make up the figure that leads, some of them taken off: rows by the beginning of their key, rows the server says are
 * counted, or other figures of the view. Null where they do not come to it.
 */
export function sumOf({ of = null, by = null, counted = null, plus = [], less = [], to = null }, { lead, tiles, blocks }) {
    const goal = to ? tileOf(tiles, to) : lead;
    const block = of ? partOf(blocks, of) : null;
    if (!goal || !isKnown(goal.value) || (of !== null && (!block || !isHere(block)))) return null;
    const name = block?.columns[0].key;
    const rows = (block?.rows ?? []).map(({ key, link = null, cells }) => ({ key, link, title: cells[name], value: cells[by], says: `${cells[counted]?.key ?? ''}` }));
    const those = (names, back) => names.flatMap((one) => (block ? rows.filter(({ key }) => key.startsWith(`${one}-`)) : [tileOf(tiles, one)]).filter(Boolean)).map((one) => ({ ...one, value: back && isKnown(one.value) ? turned(one.value) : one.value }));
    const all = counted ? rows.filter(({ says }) => says.endsWith('.yes')) : [...those(plus, false), ...those(less, true)];
    if (all.length < 2 || all.some(({ value }) => placeOf(value) === null || !isAlike(value, goal.value))) return null;
    const [first, ...others] = all;
    const own = {
        key: 'sum', kind: 'steps', title: block?.title ?? null, says: null, from: { title: first.title, value: first.value, link: first.link },
        steps: others.filter(({ value }) => placeOf(value) !== 0).map(({ key, title, value, link }) => ({ key, title, value, link })), to: { title: goal.title, value: goal.value, link: goal.link ?? null },
    };

    return own.steps.length > 0 && comesOut(own) ? { kind: 'steps', block: own, told: block ? [] : [...plus, ...less], also: block ? [] : [...plus, ...less].map((key) => tileOf(tiles, key)) } : null;
}

/** Rows that come on a day, the first of their days that is known; without those that have come already, or those that stand (`stands`) as the figure beside them says. */
export function alongOf({ of, day, unless = null, name = null, stands = null }, { blocks }) {
    const block = partOf(blocks, of);
    if (block?.kind === 'timeline') return block.entries.length === 0 ? null : { kind: 'along', title: block.title, days: block.entries.map((one, at) => ({ key: String(at), link: one.link ?? null, title: one.title, day: dayOn(one.at) })), told: [] };
    if (!block || block.kind !== 'table') return null;
    const dayOf = ({ cells }) => [day].flat().map((key) => cells[key]).find(Boolean) ?? null;
    const rows = block.rows.filter((row) => dayOf(row) !== null && (unless === null || !row.cells[unless]) && (stands === null || Object.values(row.cells).some((cell) => `${cell?.said?.key ?? cell?.key ?? ''}`.endsWith(`.${stands}`))));

    return rows.length === 0 ? null : { kind: 'along', title: block.title, days: rows.map((row) => ({ key: row.key, link: row.link, title: row.cells[name ?? block.columns[0].key], day: dayOf(row) })), told: [] };
}

/** How many of a greater number, both told by the view: seventy orders late among the seventy-six that are open. */
export function amongOf({ within }, { lead, tiles }) {
    const all = tileOf(tiles, within);
    const [count, of] = [placeOf(lead?.value), placeOf(all?.value)];

    return count > 0 && of !== null && count <= of ? { kind: 'among', tile: lead, whole: all.title, says: all.says ?? null, count, of, told: [within], also: [{ ...all, says: null }] } : null;
}

/** One figure stands large and another of the same matter, a number of things, is drawn under it. */
export function countOf({ tile }, { tiles }) {
    const own = tileOf(tiles, tile);

    return own && placeOf(own.value) > 0 ? { kind: 'count', tile: own, told: [tile], also: [{ ...own, says: null }] } : null;
}

/** Days that turn into days: what lies in goods and with customers, less what suppliers wait, is how long money is out. */
export function turnOf({ lead, plus, less }, tiles) {
    const made = sumOf({ plus, less, to: lead }, { lead: null, tiles, blocks: [] });

    return made ? { to: tileOf(tiles, lead), plus: plus.map((key) => tileOf(tiles, key)), less: less.map((key) => tileOf(tiles, key)) } : null;
}
