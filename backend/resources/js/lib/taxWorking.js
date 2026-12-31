/*
 * A tax worked out line by line, and what stands behind each line.
 *
 * Every figure is the server's. Nothing here adds, converts or rounds.
 */
import { asWritten, inLocale } from './bilingual.js';
import { formatDateRange } from './format.js';
import { plainDecimal } from './legalProducts.js';
import { decimalSign } from './money.js';
import { rateInWords } from './publishedRates.js';

export const KINDS = ['vat_return', 'sales_tax', 'corporate_tax', 'withholding_tax'];

/** What stands behind a line, in words: how it was reached, or why there is no figure, then what it was read from. */
export function saidOf(line, locale, read) {
    const records = line.working?.records;

    return [inLocale(line, 'how', locale) ?? inLocale(line.amount, 'detail', locale), records?.count > 0 && read(records)].filter(Boolean);
}

/** What a kept working is called: the tax, the place abroad where it is about one, and its days. */
export function keptTitle({ kind, place, from, to }, t, locale) {
    const said = { what: t(`legal.taxWork.kind.${kind}`), period: formatDateRange(from, to, locale) };

    return place
        ? t('legal.taxWork.working.keptTitleIn', { ...said, place: asWritten(inLocale(place, 'name', locale)) })
        : t('legal.taxWork.working.keptTitle', said);
}

/** What the working comes to: the last total of all. */
export const resultOf = (working) => working.lines.findLast(({ level }) => level === 'total')?.amount ?? null;

/** The places the lines were rounded to. One answer, unless two of them follow different rules. */
export const placesRounded = (working) => [...new Set(working.lines.map((line) => line.working?.rounding?.places).filter((places) => places !== undefined))];

/**
 * The lines that hold amounts of another currency, with the published rate each was taken at.
 *
 * A conversion is carried to six places, and is said to as many of them as it needs.
 */
export function conversionsOf(working, { t, locale, amount }) {
    const word = (key, params) => t(`legal.taxWork.working.${key}`, params);

    return working.lines.map((line) => ({
        key: line.key,
        name: inLocale(line, 'label', locale),
        said: (line.working?.amounts ?? []).filter(({ rates }) => rates?.length > 0).map((one) => word('converted', {
            amount: amount(plainDecimal(one.amount), one.currency, 2),
            rate: one.rates.map((rate) => rateInWords(rate, { t, locale })).join('; '),
            result: amount(plainDecimal(one.comes_to), line.working.currency.code, line.working.rounding?.places ?? 2),
        })),
    })).filter(({ said }) => said.length > 0);
}

const isKnown = (amount) => amount?.value !== null && amount?.value !== undefined;
const isNought = (amount) => isKnown(amount) && decimalSign(amount.value) === 0;
const bySize = (a, b) => Math.abs(Number(b.amount?.value ?? 0)) - Math.abs(Number(a.amount?.value ?? 0));

/**
 * The lines of a working under the headings they stand beneath: `{ key, name, total, steps, noughts, memos }`. The steps run from the
 * largest to the smallest, one whose amount is not known before them all, and those that come to nothing are kept apart. The total of a
 * part is the server's: the last of them where one follows another, as the tax follows the credits counted, and the one before it is
 * read beside the steps.
 */
export function partsOf(working) {
    const parts = [];
    const open = (heading) => { parts.push({ key: heading?.key ?? `part-${parts.length}`, heading: heading ?? null, total: null, steps: [], noughts: [], memos: [] }); return parts.at(-1); };

    for (const line of working.lines) {
        const part = line.level === 'heading' || parts.length === 0 || parts.at(-1).total !== null && line.level === 'line' ? open(line.level === 'heading' ? line : null) : parts.at(-1);
        if (line.level === 'heading') continue;
        if (line.level === 'total') {
            if (part.total !== null) part.memos.push(part.total);
            part.total = line;
        }
        else if (line.level === 'memo') part.memos.push(line);
        else (isNought(line.amount) ? part.noughts : part.steps).push(line);
    }

    return parts.map((part) => ({ ...part, steps: [...part.steps.filter(({ amount }) => !isKnown(amount)), ...part.steps.filter(({ amount }) => isKnown(amount)).toSorted(bySize)] }));
}

/** As many steps as a drawing can hold and be read. */
const STEPS = 8;

/**
 * The way to the last total: `steps` as `charts/Waterfall` takes them, from what the total says it is made of. Where that is one other
 * total, the steps are that one's. One line at one rate has no way and is `only`.
 */
export function wayOf(working, locale) {
    const none = { steps: [], only: null, currency: working.currency, decimals: 2 };
    const last = working.lines.findLast(({ level }) => level === 'total');
    if (!isKnown(last?.amount)) return none;

    const byKey = new Map(working.lines.map((line) => [line.key, line]));
    const madeOf = (line) => Object.entries(line?.made_of ?? {}).map(([key, sign]) => ({ line: byKey.get(key), sign })).filter(({ line: one }) => one && !isNought(one.amount));
    let parts = madeOf(last);
    while (parts.length === 1 && parts[0].line.level === 'total' && parts[0].sign > 0) parts = madeOf(parts[0].line);

    // Lines are read by their size. Totals keep the order of the return, for each is taken from the one before it.
    if (parts.every(({ line }) => line.level === 'line')) parts = parts.toSorted((a, b) => bySize(a.line, b.line));

    const decimals = String(last.amount.value).split('.')[1]?.length ?? 0;
    if (parts.length === 1 && parts[0].line.rate !== null && isKnown(parts[0].line.base)) {
        const { line } = parts[0];

        return { ...none, decimals, only: { name: inLocale(line, 'label', locale), base: line.base, percent: line.rate } };
    }
    if (parts.length < 2 || parts.length > STEPS || parts.some(({ line }) => !isKnown(line.amount) || line.amount.currency !== last.amount.currency)) return none;

    return { ...none, decimals, currency: last.amount.currency, steps: [
        ...parts.map(({ line, sign }) => ({ key: line.key, name: inLocale(line, 'label', locale), value: String(line.amount.value).replace(/^-/u, ''), sign: decimalSign(line.amount.value) * sign, colour: decimalSign(line.amount.value) * sign > 0 ? 'sky' : 'chalk' })),
        { key: last.key, name: inLocale(last, 'label', locale), value: last.amount.value },
    ] };
}

/** Whether there is a way to draw. */
export const isDrawn = (working) => { const { steps, only } = wayOf(working, 'en'); return steps.length > 0 || only !== null; };

/**
 * The lines of a working whose total is not known, for `WorkingHeld`: each with its size among them, by what it was charged on, and
 * whether it is one that holds the total up. Nothing where the total is known, or where no line of it says why it is not.
 */
export function heldBy(working) {
    const result = resultOf(working);
    if (result === null || isKnown(result)) return [];

    const lines = working.lines.filter(({ level }) => level === 'line');
    if (lines.every(({ amount }) => isKnown(amount))) return [];
    const isOpen = ({ amount }) => !isKnown(amount);
    const isSized = lines.filter(isOpen).every(({ base }) => isKnown(base) && decimalSign(base.value) !== 0);

    return lines.filter((line) => !isSized || isKnown(line.base) && decimalSign(line.base.value) !== 0)
        .map((line) => ({ ...line, isOpen: isOpen(line), size: isSized ? Math.abs(Number(line.base.value)) : 1 }))
        .toSorted((a, b) => Number(b.isOpen) - Number(a.isOpen) || b.size - a.size);
}
