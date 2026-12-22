/*
 * What belongs beneath a group of figures: why some of them are missing, and what the estimated
 * ones rest on.
 *
 * Each sentence once, with the names of the figures it is about. The server sends its reason with
 * every figure, so a period with no exchange rate arrives as the same sentence four times over,
 * and printed four times it reads as four problems.
 */
import { basisText, isEstimate, isRange, unavailableText } from './metric.js';

function sentenceFor(metric, { t, locale, basis }) {
    if (isEstimate(metric)) return basis && metric.basis ? basisText(metric, t, locale) : null;
    if (isRange(metric)) return t('metric.rangeNote');

    if (metric?.state === 'ok') return null;

    const why = unavailableText(metric, t, locale);

    // "Not available" already stands where the figure would be. Said again beneath it, it reads as a
    // reason that was meant to be here and is not.
    return why === t('metric.unavailable') ? null : why;
}

/**
 * @param {Array<{label: string, metric: object|null}>} figures
 * @param {{t: Function, locale: string, basis?: boolean}} reader `basis` asks for what each estimate rests on as well
 * @returns {Array<{text: string, labels: string[], all: boolean}>} `all` where it holds for every figure in the group
 */
export function figureNotes(figures, reader) {
    const said = new Map();

    for (const { label, metric } of figures) {
        const text = sentenceFor(metric, reader);

        if (text) said.set(text, [...(said.get(text) ?? []), label]);
    }

    return [...said].map(([text, labels]) => ({ text, labels, all: labels.length === figures.length }));
}

/**
 * How many columns a group of figures is laid out in where there is room for all of them.
 *
 * Up to five on one line; more than that in rows as even as they can be, so that seven are four and
 * three rather than five and two.
 */
export function figureColumns(count) {
    return count <= 5 ? Math.max(count, 1) : Math.ceil(count / Math.ceil(count / 5));
}
