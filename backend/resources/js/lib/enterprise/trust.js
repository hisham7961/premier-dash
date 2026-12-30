/* What the pages of contradictions, changes and believed sources share. */

/** The fields of the kinds of data that hold an amount, by their names. A code or a quantity is written as it was told. */
const MONEY = new Set(['goods', 'reduction', 'shipping', 'other_charges', 'tax', 'total', 'amount', 'shipping_back', 'fee', 'price', 'was_price', 'least_spend', 'captured', 'refunded', 'fee_tax', 'net', 'paid_amount', 'fee_back', 'recovered',
    'gross', 'fees', 'refunds', 'held_back', 'released', 'other', 'original_amount', 'balance_after', 'debit', 'credit', 'cod_amount', 'unit_value', 'spend', 'paid', 'cost']);
const isDecimal = (value) => value === null || /^-?\d+(\.\d+)?$/.test(String(value));
export const isMoneyOf = ({ field, counts, other }) => MONEY.has(field) && isDecimal(counts) && isDecimal(other) && (counts ?? other) !== null;

/** The amount two records contradict each other in: the one the contradiction is weighed by, otherwise the first of them. */
export function leadingAmount({ fields, amount }) {
    const amounts = fields.filter((field) => field.is_shown && isMoneyOf(field));

    return amounts.find(({ counts }) => amount !== null && Number(counts) === Number(amount)) ?? amounts.find(({ field }) => ['total', 'amount', 'net', 'gross'].includes(field)) ?? amounts[0] ?? null;
}

const MINOR = new Map();
/** The places an amount is written with here: those of its currency, and more only where one of the two holds more. The records are kept at one scale for every currency. */
export function placesOf(currency, ...values) {
    if (!MINOR.has(currency)) MINOR.set(currency, currency ? new Intl.NumberFormat('en', { style: 'currency', currency }).resolvedOptions().maximumFractionDigits : 0);

    return Math.max(MINOR.get(currency), ...values.filter((value) => value !== null).map((value) => (String(value).split('.')[1] ?? '').replace(/0+$/, '').length));
}
