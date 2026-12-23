/*
 * A tax worked out line by line, as `StatementTable` draws one, and what stands behind each line.
 *
 * Every figure is the server's. Nothing here adds, converts or rounds.
 */
import { percentText } from './agreements.js';
import { asWritten, inLocale } from './bilingual.js';
import { formatDateRange } from './format.js';
import { plainDecimal } from './legalProducts.js';

export const KINDS = ['vat_return', 'sales_tax', 'corporate_tax', 'withholding_tax'];

/** `read` says how many records a line was worked out from, in the reader's language. */
export function statementRows(working, company, read) {
    return working.lines.map((line) => {
        const { amount, base } = line;
        const count = line.working?.records?.count ?? 0;
        // How it was reached, or why there is no figure, then what it was read from. A heading has neither.
        const note = (key) => [line[key.how] ?? amount?.[key.detail], count > 0 && read(count)].filter(Boolean).join(' ') || null;

        return {
            key: line.key,
            company,
            currency: amount?.currency ?? base?.currency ?? working.currency,
            level: line.level,
            line: line.label,
            line_ar: line.label_ar,
            place: line.place,
            place_ar: line.place_ar,
            base: base?.value ?? null,
            rate: percentText(line.rate),
            amount: amount?.value ?? null,
            note: note({ how: 'how', detail: 'detail' }),
            note_ar: note({ how: 'how_ar', detail: 'detail_ar' }),
        };
    });
}

export function statementColumns(working, t) {
    const word = (key) => t(`legal.taxWork.working.${key}`);
    const has = (key) => working.lines.some((line) => line[key] !== null);

    return [
        { id: 'line', type: 'text', label: word('line') },
        ...(has('base') ? [{ id: 'base', type: 'money', label: word('base') }] : []),
        ...(has('rate') ? [{ id: 'rate', type: 'text', label: word('rate') }] : []),
        { id: 'amount', type: 'money', label: word('amount') },
    ];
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
export function conversionsOf(working, { t, locale, amount, day }) {
    const word = (key, params) => t(`legal.taxWork.working.${key}`, params);

    return working.lines.map((line) => ({
        key: line.key,
        name: inLocale(line, 'label', locale),
        said: (line.working?.amounts ?? []).filter(({ rates }) => rates?.length > 0).map((one) => word('converted', {
            amount: amount(plainDecimal(one.amount), one.currency, 2),
            rate: one.rates.map((rate) => word('rateOf', { rate: plainDecimal(rate.rate), currency: rate.currency, per: rate.per, on: day(rate.published_on) })).join('; '),
            result: amount(plainDecimal(one.comes_to), line.working.currency.code, line.working.rounding?.places ?? 2),
        })),
    })).filter(({ said }) => said.length > 0);
}
