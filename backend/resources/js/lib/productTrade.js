/*
 * What is sold and in stock of a product, beside the files kept of it.
 *
 * The figures are the reports' own, each as sure as the report says it is. What is said about them is
 * what is on file and what is not. A sale is never called unlawful here.
 */
import { asWritten, inLocale, saidIn } from './bilingual.js';
import { countryName } from './countries.js';
import { figureNotes } from './figureNotes.js';
import { formatDate, formatList, formatNumber } from './format.js';
import { plainDecimal } from './legalProducts.js';
import { isAvailable } from './metric.js';
import { decimalSign } from './money.js';

/** A country as the register of places has it. One only the books know goes by the name it has everywhere. */
export const soldTo = (country, locale) => (country.id === null ? countryName(country.code, locale) : inLocale(country, 'name', locale));

/** `1,250 kg`, to the part of a unit it was counted to. Where the books name no unit, that is said. */
export function quantityText(metric, { t, locale }) {
    if (!isAvailable(metric)) return t('metric.unavailable');

    const figure = plainDecimal(metric.value);
    const decimals = Math.min(3, figure.split('.')[1]?.length ?? 0);
    const [unit, ...others] = metric.meta?.units ?? [];
    const counted = metric.meta?.units_unknown === true ? `(${t('metric.unitUnknown')})` : asWritten(unit);

    return [formatNumber(figure, { locale, decimals }), others.length === 0 ? counted : ''].filter(Boolean).join(' ');
}

/** Whether more went out than came back. A quantity that cannot be given was sold all the same. */
export const wasSold = ({ quantity }) => !isAvailable(quantity) || decimalSign(quantity.value) > 0;

/** The countries a product is sold to where no file of it is in force. */
export const soldWithout = (lines) => (lines ?? []).filter(({ flag }) => flag !== null);

/**
 * Every place a product is sold to or has a file for, each once: the country with its files of the company that sells there, and
 * then the markets with a file and no line of sales. A file of a part of a country stands with the whole of it, as its sales do.
 *
 * @returns {Array<{ key: string, line: object|null, files: object[], sold: object|null }>}
 */
export function placesOf({ files, trade }) {
    const left = new Set(files);
    const sold = trade.countries.filter(({ country }) => country !== null).map((line) => {
        const own = files.filter((file) => file.id === line.file?.id
            || (file.company_id === line.company_id && [file.market.id, file.trade.country?.id].includes(line.country.id ?? NaN)));
        own.forEach((file) => left.delete(file));

        return { key: `${line.company_id}-${line.country.code}`, line, files: own, sold: line.quantity };
    });

    return [...sold, ...[...left].map((file) => ({ key: `file-${file.id}`, line: null, files: [file], sold: file.trade.sold }))];
}

/** What is on file for a country it is sold to, in the words of the file where there is one. */
export function onFileThere({ flag, file }, { t, locale }) {
    if (flag === 'no_file') return t('legal.products.trade.noFile');
    if (flag === 'only_in_part') return t('legal.products.trade.onlyInPart', { market: inLocale(file.market, 'name', locale) });

    return inLocale(file, 'reason', locale) ?? t('legal.products.trade.notInForce');
}

/** What the sales of a list or a page are, and what of them is not known or not shown. */
export function salesNotes({ from, to, read_from: readFrom, withheld, unread }, { t, locale }) {
    const day = (on) => formatDate(on, locale);

    return [
        withheld === null && t('legal.products.trade.period', { from: day(from), to: day(to) }),
        readFrom && t('legal.products.trade.readFrom', { on: day(readFrom) }),
        saidIn(withheld, locale),
        unread.length > 0 && t('legal.products.trade.unread', { companies: formatList(unread.map(({ name }) => asWritten(name)), locale) }),
    ].filter(Boolean);
}

/** The same for the page of one product: why a figure is missing or an estimate, and what stands beside no file. */
export function tradeNotes({ sales, stock, countries }, files, reader) {
    const { t, locale } = reader;
    const shown = files.flatMap(({ market, trade }) => [trade.sold, trade.stock].filter(Boolean).map((metric) => ({ label: inLocale(market, 'name', locale), metric })));
    const nowhere = countries.filter((line) => line.country === null && wasSold(line));

    return [...new Set([
        ...salesNotes(sales, reader),
        ...nowhere.map(({ quantity }) => t('legal.products.trade.noCountry', { what: isAvailable(quantity) ? quantityText(quantity, reader) : t('legal.products.trade.some') })),
        files.some(({ trade }) => trade.sold !== null && trade.country !== null) && t('legal.products.trade.wholeCountry'),
        saidIn(stock.withheld, locale) ?? (files.length > 0 && t('legal.products.trade.stockIs')),
        ...figureNotes(shown, { ...reader, basis: true }).map(({ text, labels, all }) => (all ? text : t('legal.products.trade.noteOf', { of: formatList([...new Set(labels)], locale), text }))),
    ].filter(Boolean))];
}

/** What stands on a file about its sales and its stock. What this reader is not shown is named with its reason. */
export function tradeFacts({ trade }, reader) {
    const { t, locale } = reader;
    if (!trade) return [];

    const { sold, stock, country, sales, warehouses } = trade;
    const because = (metric) => figureNotes([{ label: '', metric }], { ...reader, basis: true }).map(({ text }) => text);
    const there = warehouses.filter(({ quantity }) => quantity !== null);

    return [
        {
            key: 'sold', label: t('legal.products.trade.soldHere'), value: sold ? quantityText(sold, reader) : t('legal.shared.withheld'),
            note: sold
                ? [country && t('legal.products.trade.inAll', { country: soldTo(country, locale) }), ...because(sold), sales.read_from && t('legal.products.trade.readFrom', { on: formatDate(sales.read_from, locale) })].filter(Boolean).join(' ')
                : saidIn(sales.withheld, locale),
        },
        {
            key: 'stock', label: t('legal.products.trade.stock'), value: stock ? quantityText(stock, reader) : t('legal.shared.withheld'),
            note: stock
                ? [...because(stock), there.length > 0
                    ? t('legal.products.trade.inWarehouses', { list: formatList(there.map(({ name, quantity }) => t('legal.products.trade.inWarehouse', { what: quantityText(quantity, reader), warehouse: asWritten(name) })), locale) })
                    : t('legal.products.trade.ofCompany')].join(' ')
                : saidIn(trade.stock_withheld, locale),
        },
    ];
}

/** That it is sold here although nothing in force lets it be, or null where there is nothing to say. */
export function soldHere({ market, trade }, { t, locale }) {
    if (!trade?.flag) return null;

    const here = inLocale(market, 'name', locale);
    const country = trade.country ? soldTo(trade.country, locale) : here;
    const which = trade.flag === 'only_in_part' ? 'soldBeside' : 'soldUnder';

    return { title: t(`legal.products.trade.${which}`, { country }), why: t(`legal.products.trade.${which}Why`, { country, market: here }) };
}
