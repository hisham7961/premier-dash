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

const AMOUNT = /^(-?\d+(?:\.\d+)?) ([A-Z]{3}), where (-?\d+(?:\.\d+)?) \2 are usual\.$/;
const COUNT = /^(-?\d+(?:\.\d+)?) records, where (-?\d+(?:\.\d+)?) are usual\.$/;
/** What a source told on a day beside what is usual, as the server's sentence holds them, or null where the change is no figure. A test holds the sentence. */
export function againstUsual({ says }) {
    const text = says?.text ?? '';
    const amount = AMOUNT.exec(text);
    if (amount) return { found: amount[1], usual: amount[3], currency: amount[2] };
    const count = COUNT.exec(text);

    return count ? { found: count[1], usual: count[2], currency: null } : null;
}

/** The changes by who told them, and of one source by what they are of: the newest first, as they come. */
export function bySource(drifts) {
    const found = new Map();
    for (const one of drifts) {
        const its = found.get(one.source) ?? { source: one.source, drifts: [], lanes: new Map() };
        const read = againstUsual(one);
        const key = [one.source, one.dataset_title.text, one.kind_title.text, read?.currency ?? ''].join('|');
        const lane = its.lanes.get(key) ?? { key, source: one.source, dataset: one.dataset_title, kind: one.kind_title, items: [] };
        lane.items.push({ id: one.id, day: one.day, ...(read ?? { found: null, usual: null, currency: null }) });
        its.lanes.set(key, lane);
        its.drifts.push(one);
        found.set(one.source, its);
    }

    return [...found.values()].map((its) => ({ ...its, lanes: [...its.lanes.values()] }));
}
