/*
 * What a company said of its supply, as it stands today: what holds beside what was never said. The rules come as a list, the newest first;
 * a page asks what a bill is divided by now, what a supplier is measured by and what a store holds, and those are its questions here.
 */
import { formatNumber } from '../format.js';

export const DIVIDING = 'dividing';
/** The end of the thread of a bill nobody said anything about: it is divided as it says itself. */
export const ITSELF = 'itself';
/** Shares belong to one consignment and are given in a form of their own. */
export const SHARE = 'share';

const holds = ({ state }) => state.value === 'holds';
const waits = ({ state }) => state.value === 'proposed';
const isOfAll = (rule) => rule.kind.value === DIVIDING && !rule.consignment;

/** Every kind of bill with the rule that holds for all consignments and the one that waits for a yes. */
export const billsOf = (rules, bills) => bills.map((bill) => {
    const its = rules.filter((rule) => isOfAll(rule) && rule.bill?.value === bill.value);

    return { ...bill, rule: its.find(holds) ?? null, asked: its.find(waits) ?? null };
});

/** What each part of the score weighs now, and the rule that says so: null where nobody approved any and the usual ones stand. */
export function weightsOf(rules, parts, usual) {
    const rule = rules.find((one) => one.kind.value === 'score' && holds(one)) ?? null;
    const said = new Map((rule?.says ?? []).map(({ value, is }) => [value, Number(is)]));

    return { rule, parts: parts.map((part) => ({ ...part, weight: said.get(part.value) ?? (rule ? 0 : usual?.[part.value] ?? null) })) };
}

/** The stores with what holds of them. One that is no longer offered and still has a rule stands with them. */
export function storesOf(rules, stores) {
    const its = rules.filter((one) => one.kind.value === 'store' && holds(one));
    const gone = its.filter(({ store }) => !stores.some(({ value }) => value === store.value)).map(({ store }) => store);

    return [...stores, ...gone].map((store) => ({ ...store, rule: its.find((rule) => rule.store.value === store.value) ?? null }));
}

/** What a store was said to hold, told in its own table and not again among the rules. */
export const isStoreNow = (rule) => rule.kind.value === 'store' && holds(rule);

/** A quantity with every place that was said, and no nought after it. */
export const asSaid = (value, locale) => formatNumber(value, { locale, decimals: (String(value).match(/\.(\d*?)0*$/)?.[1] ?? '').length });
