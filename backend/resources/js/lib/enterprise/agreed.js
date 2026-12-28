/* How the numbers of a term are written: as they stand in it, with no digit that nobody said. */
import { formatNumber, quantityDecimals } from '../format.js';
import { decimalsOf, formatDecimal } from '../money.js';

export const figure = (value, locale) => formatNumber(value, { locale, decimals: quantityDecimals(value, 4) });
export const amount = (value, currency, locale) => `${formatDecimal(value, { decimals: decimalsOf(String(value), 2), locale })} ${currency}`;
/** Facts of different kinds one after the other: a comma of the language between them and no word that joins them, each apart from its neighbour. */
export const inLine = (facts, locale) => facts.filter(Boolean).map((one) => `\u2068${one}\u2069`).join(locale === 'ar' ? '، ' : ', ');
