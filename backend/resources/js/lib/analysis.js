/*
 * Reading an answer from the Business Intelligence engine.
 *
 * Every analytical surface — the Statistics Centre, the Data Explorer, a saved analysis —
 * gets back the same envelope, so these helpers exist once rather than once per page:
 *
 *   { rows: [{ keys, labels, bucket, metrics }], totals, metrics, total_groups, meta }
 *
 * `meta.definitions` carries the full contract of every metric in the answer, which is what
 * lets a column know its own label in both languages, whether it is money, how many decimals
 * it takes and whether a total may be produced by addition. Nothing here invents a label or
 * a precision: if the server did not say, the column does not claim.
 */

import { formatFacts } from './format.js';
import { metricDecimals } from './metric.js';

/** The metric contract for each returned column, keyed by id. */
export function definitionsOf(meta) {
    const out = {};
    (meta?.definitions ?? []).forEach((definition) => {
        if (definition?.id) out[definition.id] = definition;
    });
    return out;
}

/** A metric's label in the reader's language, falling back to its identifier. */
export function metricLabel(definition, locale) {
    if (!definition) return '';
    return (locale === 'ar' ? definition.label_ar : definition.label) || definition.label || definition.id;
}

export function metricDescription(definition, locale) {
    if (!definition) return '';
    return (locale === 'ar' ? definition.description_ar : definition.description) || '';
}

/** How a figure should be rendered: money, percent, quantity or a plain count. */
export function metricKind(definition) {
    switch (definition?.value_type) {
        case 'money':
            return 'money';
        case 'percent':
            return 'percent';
        case 'quantity':
            return 'quantity';
        default:
            return 'count';
    }
}

/**
 * Decimals for a figure: the server states them on money, and a ratio takes two. A count
 * takes none — a number of orders with three decimals reads as a bug.
 */
export function decimalsFor(metric, definition, fallbackDecimals) {
    const kind = metricKind(definition);
    if (kind === 'money') return metricDecimals(metric, fallbackDecimals ?? 2);
    if (kind === 'percent') return 2;
    if (kind === 'quantity') return metricDecimals(metric, 0);
    return 0;
}

/*
 * `keys` and `labels` arrive keyed by dimension — { company: 1 }, { company: 'Cedarline' }
 * — in the order the question asked for them, so both are read through Object.values rather
 * than as arrays.
 */

/**
 * The label of one row: the dimension labels joined, or the time bucket for a series.
 *
 * Most groups are already names — a customer, a product, a brand. A few are codes, because
 * what they group by has no name of its own: `zero_or_exempt`, `collected`. For those the
 * engine sends the words in `meta.dimension_values`, and they are used here so a row never
 * reaches the reader as an identifier.
 */
export function rowLabel(row, { bucketFormatter = null, unnamed = '—', meta = null, locale = 'en' } = {}) {
    const words = meta?.dimension_values ?? meta?.engine?.dimension_values ?? {};
    const entries = Object.entries(row?.labels ?? {});
    if (entries.length) {
        // A group whose name was never recorded still has to be nameable on the axis.
        return formatFacts(entries
            .map(([dimension, label]) => {
                if (label === null || label === '') return unnamed;
                const word = words?.[dimension]?.[label];
                if (!word) return label;
                return (locale === 'ar' ? word.ar : word.en) || label;
            }), locale);
    }
    if (row?.bucket) return bucketFormatter ? bucketFormatter(row.bucket) : row.bucket;
    return '';
}

/** A stable identity for a row, so Vue can key a list that re-sorts. */
export function rowKey(row, index) {
    const keys = Object.values(row?.keys ?? {});
    if (keys.length) return `k:${keys.join('|')}`;
    if (row?.bucket) return `b:${row.bucket}`;
    return `i:${index}`;
}

/**
 * The columns a table should show: one per metric the answer actually returned, in the
 * order the question asked for them.
 *
 * The labels, units and sort rules come from `meta.definitions`, which the engine sends
 * alongside every answer. The metric identifier is a fallback for a definition the server
 * did not describe, never the intended heading: a reader should see "Gross profit", not
 * `gross_profit`.
 */
export function metricColumns(result, meta, locale) {
    const definitions = definitionsOf(meta ?? result?.meta);
    return (result?.metrics ?? []).map((id) => {
        const definition = definitions[id];
        return {
            key: id,
            label: metricLabel(definition, locale) || id,
            description: metricDescription(definition, locale),
            kind: metricKind(definition),
            numeric: true,
            align: 'end',
            sortable: definition?.sortable !== false,
            definition,
        };
    });
}

/**
 * Whether a column's total was produced by addition.
 *
 * A distinct count or a ratio is recomputed over the whole set instead, and the interface
 * says so rather than letting a reader assume the column adds up.
 */
export function totalIsASum(definition) {
    return definition?.totals_by_sum === true;
}

/**
 * Which of the chosen figures the tax switch cannot move, in the reader's language.
 *
 * Only revenue and the invoiced total have a gross sibling recorded against them. An average
 * order value, a margin, a profit or a discount is computed from net columns and stays net
 * whatever the switch says, so a table can hold a gross revenue beside a net average and look
 * entirely consistent. Returns an empty list on the net reading, where the two agree and the
 * sentence would be noise.
 *
 * @param {Array} chosen metric definitions, as the catalogue returns them
 * @param {string} tax the presentation in force: excluding, including, tax_only or breakdown
 * @param {string} locale
 * @returns {string[]} the labels of the figures that stay net
 */
export function figuresThatStayNet(chosen, tax, locale) {
    return figuresOnAnotherBasis(chosen, tax, locale).staysNet;
}

/**
 * The figures in an answer whose tax basis is not the one the answer is presented on.
 *
 * The three disclosures in this product all tested for ONE VALUE of the presentation — "if
 * the reader asked for gross, name the figures that stayed net" — and returned nothing on
 * the net reading. Disagreement is symmetrical, and the net reading is the default: a figure
 * recorded only gross, such as the invoiced total a collected share is measured against,
 * sits beside net ones on the default reading and was never disclosed in any presentation.
 * An owner reading `invoiced_over_time` divides the settled amount by the invoiced total
 * printed next to it, gets a percentage that does not match the collected-share column, and
 * nothing on the screen says the denominator was tax-inclusive.
 *
 * So the question is not "did the reader ask for gross" but "do these figures share a basis".
 *
 * A figure that responds to the switch is never named: it is on whichever basis was asked
 * for, by construction. A figure tax never enters — stock at cost, a count — is never named
 * either: naming it would imply it has a reading it does not have.
 *
 * @param {Array} chosen metric definitions, as the catalogue returns them
 * @param {string} tax the presentation in force: excluding, including, tax_only or breakdown
 * @param {string} locale
 * @returns {{staysNet: string[], staysGross: string[]}} labels, by the side they are on
 */
export function figuresOnAnotherBasis(chosen, tax, locale) {
    if (!Array.isArray(chosen)) return { staysNet: [], staysGross: [] };

    // Only `excluding` presents the net figure; the other three all move revenue off it.
    const presentedNet = tax === 'excluding';

    const fixed = chosen.filter((metric) => metric && metric.responds_to_tax_switch !== true);
    const label = (metric) => metricLabel(metric, locale);

    return {
        // Named only where the answer is presented gross: on the net reading they agree.
        staysNet: presentedNet ? [] : fixed.filter((m) => m.tax_basis === 'net').map(label),
        // And the mirror, which nothing used to say: named only on the net reading.
        staysGross: presentedNet ? fixed.filter((m) => m.tax_basis === 'gross').map(label) : [],
    };
}

/**
 * Why a figure in this answer is an estimate, said once.
 *
 * The totals are the authority: their basis describes the whole answer, where a row's
 * describes only that row. Twenty rows would otherwise produce twenty near-identical
 * sentences that nobody reads. Rows are only consulted when there are no totals, and the
 * individual cells carry their own basis on hover regardless.
 */
export function estimateNotes(result, locale) {
    const notes = [];
    const seen = new Set();
    const consider = (metric) => {
        if (metric?.state !== 'estimated' || !metric.basis) return;
        const sentence = (locale === 'ar' && metric.basis_ar) || metric.basis;
        if (seen.has(sentence)) return;
        seen.add(sentence);
        notes.push(sentence);
    };

    const totals = Object.values(result?.totals ?? {});
    totals.forEach(consider);
    if (notes.length > 0) return notes;

    (result?.rows ?? []).forEach((row) => Object.values(row?.metrics ?? {}).forEach(consider));
    return notes.slice(0, 1);
}

/** The dimensions a drilldown can add, given what has already been used. */
export function remainingDimensions(dimensions, used, maximum = 3) {
    if ((used?.length ?? 0) >= maximum) return [];
    return (dimensions ?? []).filter((dimension) => dimension.available && !used.includes(dimension.id));
}
