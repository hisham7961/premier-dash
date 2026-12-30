/*
 * How a drawing writes its figures: with the formatter of the product, each held together in an Arabic sentence.
 *
 * Three lengths. `full` is what the server said, for the pointer, the table and whoever listens. `short` stands at a
 * mark. `tick` stands at an axis, whose name says the unit already.
 */
import { computed } from 'vue';
import { figure, isolate } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';
import { formatList, formatNumber, quantityDecimals } from '../../lib/format.js';
import { decimalsOfTick, formatDecimal, formatPercent } from '../../lib/money.js';
import { asStep, known } from './scale.js';

/** What every drawing is told about its figures. */
export const figureProps = {
    /** The code of the currency. With it every figure is money. */
    currency: { type: String, default: null },
    decimals: { type: Number, default: 2 },
    /** `money`, `number` or `percent`, where a currency does not say it. */
    kind: { type: String, default: null },
    /** Writes a figure in words of its own, `(value) => string`, where none of the three does. */
    write: { type: Function, default: null },
};

/** What every drawing hands on to its frame. */
export const frameProps = {
    /** The finding, or where there is none the name. Without it the page around the drawing says it. */
    title: { type: String, default: null },
    /** The days it covers, in words. */
    period: { type: String, default: null },
    /** What it shows, for whoever cannot see it. */
    label: { type: String, default: '' },
    /** `ready`, `loading`, `empty`, `wrong`. */
    state: { type: String, default: 'ready' },
    /** Instead of the words of the state. */
    words: { type: String, default: null },
    /** What is not known in it, in one sentence. The rest is drawn. */
    partly: { type: String, default: null },
    /** Sentences under the drawing. */
    notes: { type: Array, default: () => [] },
    /** Where the records behind it are. */
    records: { type: [String, Object], default: null },
    /** Asks again, where it went wrong. */
    again: { type: Function, default: null },
    /** `{ head: [], rows: [{ key, cells: [] }] }`, where the page has a better table than the drawing would write. */
    table: { type: Object, default: null },
    level: { type: Number, default: 3 },
};
const FRAME = Object.keys(frameProps).filter((name) => !['table', 'notes'].includes(name));
export const frameOf = (props) => Object.fromEntries([...FRAME, 'currency'].map((name) => [name, props[name]]));

export function useSay(props) {
    const { t, tn, locale } = useI18n();
    const kind = computed(() => props.kind ?? (props.currency ? 'money' : 'number'));
    const unknown = () => t('metric.unavailable');
    const isKnown = (value) => known(value) !== null;

    function full(value) {
        if (!isKnown(value)) return unknown();
        if (props.write) return props.write(value);
        if (kind.value === 'percent') return isolate(formatPercent(String(value), { locale: locale.value, decimals: Math.min(2, quantityDecimals(value)) }));
        if (kind.value === 'number') return isolate(formatDecimal(plain(value), { locale: locale.value, decimals: quantityDecimals(plain(value)) }));

        return figure(formatDecimal(plain(value), { locale: locale.value, decimals: props.decimals }), props.currency);
    }

    function short(value) {
        if (!isKnown(value)) return unknown();
        if (kind.value === 'percent') return isolate(formatPercent(String(value), { locale: locale.value, decimals: Math.min(1, quantityDecimals(value)) }));

        // What is not money is written as it is up to a thousand: a score of 60.5 is not 60 where the page beside the drawing says 60.5.
        const own = kind.value === 'number' && Math.abs(Number(value)) < 1000 ? Math.min(1, quantityDecimals(plain(value))) : 0;

        return isolate(formatDecimal(plain(value), { locale: locale.value, decimals: Math.max(own, decimalsOfTick(Number(value))), compact: true }));
    }

    const tick = (value) => (kind.value === 'percent'
        ? isolate(`${formatDecimal(String(value), { locale: locale.value, decimals: Math.min(2, quantityDecimals(value)) })}%`)
        : isolate(asStep(formatDecimal(plain(value), { locale: locale.value, decimals: decimalsOfTick(Number(value)), compact: true }))));

    /** A share from 0 to 1 as a per cent. */
    const share = (value, decimals = 1) => (value === null || !Number.isFinite(value) ? unknown() : isolate(formatPercent((value * 100).toFixed(decimals), { locale: locale.value, decimals })));
    const count = (value) => isolate(formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) }));

    /** Names in a sentence under the drawing: four of them, because the table has all. */
    const names = (list) => `${formatList(list.slice(0, 4), locale.value)}${list.length > 4 ? ' …' : ''}`;

    return { t, tn, locale, full, short, tick, share, count, names, unknown, isKnown };
}

/** A number of JavaScript as the decimal string the formatter reads: never with an exponent, never with the dust of a float. */
function plain(value) {
    if (typeof value === 'string') return value;
    const written = String(value);

    return written.includes('e') || (written.split('.')[1]?.length ?? 0) > 9 ? Number(value.toPrecision(15)).toFixed(6).replace(/\.?0+$/, '') : written;
}
