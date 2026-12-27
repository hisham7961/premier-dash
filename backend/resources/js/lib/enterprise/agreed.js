/* How the numbers of a term are written: as they stand in it, with no digit that nobody said. */
import { formatNumber, quantityDecimals } from '../format.js';
import { decimalsOf, formatDecimal } from '../money.js';

export const figure = (value, locale) => formatNumber(value, { locale, decimals: quantityDecimals(value, 4) });
export const amount = (value, currency, locale) => `${formatDecimal(value, { decimals: decimalsOf(String(value), 2), locale })} ${currency}`;
