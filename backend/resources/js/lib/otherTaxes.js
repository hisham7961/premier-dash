/*
 * Reading `/legal/entities/{id}/other-taxes` — V4 §10's other tax types.
 *
 * The endpoint answers three taxes and declines two of them, and this module's whole job is to
 * keep the decline legible. The arithmetic lives on the server; what is here is the reading, and
 * the reading is where a screen can still get it wrong.
 *
 * ## The three mistakes this module exists to prevent
 *
 * **Dropping a tax that has nothing to show.** The server deliberately sends payroll and customs
 * as present-and-unavailable, because a tax absent from a payload reads as a tax with nothing
 * owed. A client that filtered the rows with no figure would undo that on the way to the screen.
 * So `taxRows()` is driven by a fixed list of taxes and not by the keys that happen to carry a
 * value, and a tax the payload omits entirely becomes a row saying the server said nothing about
 * it — not a row saying nought, and not no row.
 *
 * **Reading "no rule" and "a rule we cannot apply" as the same sentence.** They are different
 * answers and a reader deciding whether to chase an accountant needs the right one, so a row
 * states whether rules are in force separately from whether a figure could be derived.
 *
 * **Printing the excluded suppliers' amount without its currency.** The exclusion block carries a
 * bare `amount` string and no code of its own; the code is the payload's own functional currency
 * one level up. Formatted from the figure's own scale it would still be right, but a figure in a
 * mixed-currency product without its code is a guess waiting to be made, so the code travels with
 * it from here rather than being looked up at each call site.
 *
 * Nothing here invents a figure, and nothing here turns an unavailable into a zero.
 */

/**
 * Every tax this endpoint answers, in the order a reader reads them.
 *
 * Fixed, and NOT derived from the payload's keys. The server's contract is that all three are
 * present whether or not they can be measured, and a reader of this module gets a row per tax
 * even when the server has regressed — the row then says the payload is silent about that tax,
 * which is a thing worth seeing rather than a gap worth hiding.
 *
 * The sales tax is deliberately absent: it has its own screen, with a recorded figure to compare
 * its estimate against, and a second thinner answer to the same question would be worse than a
 * pointer to the first.
 */
export const OTHER_TAXES = ['withholding', 'payroll', 'customs'];

/** A metric shape standing for "the payload said nothing", never for nought. */
function silent(tax) {
    return {
        state: 'unavailable',
        value: null,
        reason: 'data_not_available',
        detail: null,
        detail_ar: null,
        meta: { tax },
    };
}

/**
 * Whether a metric carries a figure a reader may be shown.
 *
 * Deliberately narrower than "has a value": `range` carries two bounds and no single value, and
 * a screen that read `value` off one would print `null`. This asks the same question
 * `lib/metric.js` asks and is kept here so a row can be classified without importing a renderer.
 */
function hasFigure(metric) {
    return Boolean(metric)
        && (metric.state === 'ok' || metric.state === 'estimated')
        && metric.value !== null
        && metric.value !== undefined;
}

/**
 * One row per tax, each saying what is known and — where nothing is — why.
 *
 * `state` is the row's one-word answer, and it is a word rather than a colour so that a printed
 * export says the same thing:
 *
 *   `estimated`    an estimate exists, carrying its basis.
 *   `base_only`    a base was derived and no rate settles, so no estimate is stated.
 *   `rules_only`   rules are in force and the base is not mirrored. The law exists; the records
 *                  to apply it to do not. This is payroll and customs on this platform.
 *   `nothing`      neither a rule nor a base. Not the same sentence as `rules_only`.
 *   `withheld`     this reader may not see the figures. Named, never silently dropped.
 *
 * @param {object|null} payload `response.data`
 * @returns {Array<object>}
 */
export function taxRows(payload) {
    const taxes = payload?.taxes ?? {};

    return OTHER_TAXES.map((tax) => {
        const row = taxes[tax] ?? null;
        const base = row?.base ?? silent(tax);
        const estimated = row?.estimated ?? silent(tax);
        const rules = Array.isArray(row?.rules_in_force) ? row.rules_in_force : [];

        /*
         * A withheld figure is told apart from an unmeasurable one by the server's own reason
         * code, not by guessing from the absence. The two read alike on the wire — both are
         * `unavailable` with a sentence — and they are opposite facts: one says this platform
         * cannot know, the other says this reader may not be told.
         */
        const withheld = base.reason === 'not_permitted' && estimated.reason === 'not_permitted';

        let state = 'nothing';

        if (withheld) state = 'withheld';
        else if (hasFigure(estimated)) state = 'estimated';
        else if (hasFigure(base)) state = 'base_only';
        else if (rules.length > 0) state = 'rules_only';

        return {
            tax,
            base,
            estimated,
            rules,
            state,
            /*
             * Present and empty are different, and `missing` says which. A tax the payload never
             * mentioned is a contract regression worth printing rather than a row of dashes
             * indistinguishable from an honest refusal.
             */
            missing: row === null,
            excluded: excludedSuppliers(row, payload?.currency ?? null),
        };
    });
}

/**
 * The suppliers left out of a withholding base because nothing says where they are.
 *
 * Returned with the currency attached, because the block itself carries none: the amount is in
 * the entity's functional currency, which sits one level up in the payload. Null where the server
 * sent no exclusion — which is not the same as an exclusion of nought and must not render as one.
 *
 * `amount` may itself be null while the count is not: the excluded documents were in currencies
 * that could not be added together, and the count is still the honest half of the answer.
 *
 * @param {object|null} row one entry of `data.taxes`
 * @param {string|null} currency `data.currency`
 */
export function excludedSuppliers(row, currency) {
    const block = row?.excluded_for_unknown_residence ?? null;

    if (!block) return null;

    return {
        groups: Number(block.supplier_document_groups ?? 0),
        amount: block.amount ?? null,
        currency,
        reason: block.reason ?? null,
        reasonAr: block.reason_ar ?? null,
    };
}

/**
 * The row that answers the screen's question, for the one large figure.
 *
 * The first tax with an estimate, else the first with a base, else the first row at all — so the
 * lead is the most specific thing the payload actually holds, and on this platform that is
 * withholding. Where nothing is known the lead is still a row and still names its tax: a screen
 * whose hero region disappears when every figure is unavailable is a screen that answers "we hold
 * nothing" with a blank, and a blank reads as nought.
 *
 * @param {Array<object>} rows as `taxRows()` returned them
 */
export function leadRow(rows) {
    return rows.find((row) => row.state === 'estimated')
        ?? rows.find((row) => row.state === 'base_only')
        ?? rows[0]
        ?? null;
}

/**
 * How many taxes this platform cannot measure at all, for the sentence above the rows.
 *
 * Counted rather than hard-coded at two: the mirror gains tables over time, and a sentence that
 * says "two of three" while the payload says otherwise is the kind of wrong a reader trusts.
 * `withheld` rows are NOT counted — a figure this reader may not see is not a figure the platform
 * cannot derive, and conflating them would tell an under-privileged reader that the product is
 * less capable than it is.
 *
 * @param {Array<object>} rows
 */
export function unmeasuredCount(rows) {
    return rows.filter((row) => row.state === 'rules_only' || row.state === 'nothing').length;
}
