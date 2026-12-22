/*
 * Reading `/legal/entities/{id}/other-taxes`: the taxes that are not the sales tax — V4 §10.
 *
 * Most of them cannot be worked out from this platform's records, and the server says so by name.
 * What is here keeps that legible on the way to the screen: a row for every tax, whether or not
 * there is a figure in it, and a word for how far each one gets.
 */

/**
 * The taxes this endpoint answers, in the order they are read.
 *
 * A fixed list and not the payload's own keys: a tax missing from a screen reads as a tax with
 * nothing owed, so one the server left out is a row that says so.
 */
export const OTHER_TAXES = ['withholding', 'payroll', 'customs', 'corporate_income', 'digital_services'];

/** What stands for a tax the payload said nothing about. Never a nought. */
const silent = (tax) => ({ state: 'unavailable', value: null, reason: 'data_not_available', detail: null, detail_ar: null, meta: { tax } });

const hasFigure = (metric) => (metric?.state === 'ok' || metric?.state === 'estimated')
    && metric.value !== null
    && metric.value !== undefined;

/**
 * One row per tax. `state` is how far it gets, in a word:
 *
 *   `estimated`    a figure, with what it rests on
 *   `base_only`    what it is charged on is known and no rate settles
 *   `rules_only`   a rate is in force and what it is charged on is not kept here
 *   `nothing`      neither
 *   `withheld`     there may be a figure and this reader may not see it
 *
 * @param {object|null} payload `response.data`
 */
export function taxRows(payload) {
    return OTHER_TAXES.map((tax) => {
        const row = payload?.taxes?.[tax] ?? null;
        const base = row?.base ?? silent(tax);
        const estimated = row?.estimated ?? silent(tax);
        const rules = row?.rules_in_force ?? [];

        return {
            tax,
            base,
            estimated,
            rules,
            state: stateOf(base, estimated, rules),
            credits: row?.credits ?? null,
            contested: row?.rules_ambiguous ?? [],
            changedOn: row?.rate_changed_on ?? [],
            excluded: excludedSuppliers(row),
            /** The payload never mentioned this tax, which is a fault and not a refusal. */
            missing: row === null,
            /** Where a tax is worked out country by country, each with its own figures. They are never added. */
            places: row?.places ?? [],
            /** What was left out of the figure until somebody records it. */
            waiting: row?.waiting_for ?? [],
        };
    });
}

function stateOf(base, estimated, rules) {
    // Told apart by the server's own code: `not_permitted` is about the reader, and every other
    // reason is about the records.
    if (base.reason === 'not_permitted' && estimated.reason === 'not_permitted') return 'withheld';
    if (hasFigure(estimated)) return 'estimated';
    if (hasFigure(base)) return 'base_only';

    return rules.length > 0 ? 'rules_only' : 'nothing';
}

/**
 * The suppliers left out of a withholding base because nothing says which country they are in.
 *
 * `amount` is a figure like any other, and may be missing while the count is not. Null where the
 * server left nobody out, which is not an exclusion of nought.
 */
export function excludedSuppliers(row) {
    const block = row?.excluded_for_unknown_residence ?? null;

    return block && {
        documents: Number(block.documents ?? 0),
        amount: block.amount,
        reason: block.reason ?? null,
        reasonAr: block.reason_ar ?? null,
    };
}

/** What the credits on the register do to an estimate. Empty where the register holds none against the tax. */
export function creditFigures(held, t) {
    if (![held?.counted, held?.review_required, held?.excluded].some((list) => list?.length > 0)) return [];

    return [
        { key: 'applied', label: t('legal.otherTax.creditsApplied'), metric: held.credits_applied },
        { key: 'after', label: t('legal.otherTax.afterCredits'), metric: held.liability_after_credits },
        { key: 'unused', label: t('legal.otherTax.creditUnused'), metric: held.credit_unused },
    ];
}

/** The row the page leads with: the one that gets furthest. */
export function leadRow(rows) {
    return rows.find((row) => row.state === 'estimated')
        ?? rows.find((row) => row.state === 'base_only')
        ?? rows[0]
        ?? null;
}
