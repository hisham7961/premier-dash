/*
 * The plan of a project as the feasibility engine reads it, written in one form: what it costs and brings in
 * line by line, a better and a worse case, and what money costs. The same for a piece of work of a plan, a use
 * of capital and the way into a market. What the engine works out of it is drawn by `ProjectFigures`.
 */
export const LINE_KINDS = ['outlay', 'revenue', 'variable_cost', 'fixed_cost', 'working_capital', 'residual'];
export const BASES = ['verified', 'quoted', 'observed', 'assumed'];
const CHANGED = ['revenue', 'variable_cost', 'fixed_cost', 'outlay'];
const CASES = ['best', 'worst'];

const said = (values) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== null && value !== undefined && value !== ''));

/** `strategy.parts.project.…`, whose options are asked for as `kinds.outlay` and `bases.quoted`. */
const options = (codes, t, family) => codes.map((value) => ({ value, label: t(`strategy.parts.project.${family}.${value}`) }));

export function projectFields({ t }) {
    const word = (key) => t(`strategy.parts.project.form.${key}`);
    const caseOf = (name) => [
        ...CHANGED.map((kind) => ({ key: `${name}_${kind}`, type: 'percent', label: t(`strategy.parts.project.form.${name}Changes.${kind}`) })),
        { key: `${name}_later`, type: 'number', label: word(`${name}Later`) },
        { key: `${name}_why`, type: 'text', wide: true, label: word(`${name}Why`) },
    ];

    return [
        { key: 'currency', type: 'text', label: word('currency'), required: true, hint: word('currencyHint') },
        { key: 'starts_on', type: 'date', label: word('startsOn'), required: true },
        { key: 'months', type: 'number', label: word('months'), required: true, hint: word('monthsHint') },
        {
            key: 'lines', type: 'rows', label: word('lines'), hint: word('linesHint'), add: word('addLine'), required: true,
            of: [
                { key: 'key', type: 'kept' },
                { key: 'name', type: 'text', label: word('name'), required: true },
                { key: 'kind', type: 'choice', label: word('kind'), required: true, options: options(LINE_KINDS, t, 'kinds') },
                { key: 'amount', type: 'number', label: word('amount'), hint: word('amountHint'), when: (row) => !row.each },
                { key: 'from', type: 'number', label: word('from'), hint: word('fromHint'), when: (row) => !row.each },
                { key: 'to', type: 'number', label: word('to'), when: (row) => !row.each },
                // Amounts that differ from month to month stay as they were written, and can be changed there.
                { key: 'each', type: 'text', wide: true, label: word('each'), hint: word('eachHint'), when: (row) => Boolean(row.each) },
                { key: 'basis', type: 'choice', label: word('basis'), required: true, options: options(BASES, t, 'bases') },
                { key: 'source', type: 'text', label: word('source'), hint: word('sourceHint') },
                { key: 'currency', type: 'text', label: word('lineCurrency'), hint: word('lineCurrencyHint') },
                { key: 'cash_after_months', type: 'number', label: word('cashAfter') },
                { key: 'useful_life_months', type: 'number', label: word('life'), when: (row) => row.kind === 'outlay' },
                { key: 'sells', type: 'kept' },
            ],
        },
        ...caseOf('best'),
        ...caseOf('worst'),
        { key: 'rate_percent', type: 'percent', label: word('rate'), hint: word('rateHint') },
        { key: 'rate_source', type: 'text', label: word('rateSource') },
        { key: 'rate_on', type: 'date', label: word('rateOn') },
    ];
}

/** The months of a line as one amount from one month to another, or each by itself where they differ. */
function spanOf(amounts) {
    const months = Object.entries(amounts ?? {}).map(([month, amount]) => [Number(month), amount]);
    if (months.length === 0) return {};
    const isEven = months.every(([month, amount], index) => amount === months[0][1] && amount !== null && month === months[0][0] + index);

    return isEven
        ? { amount: months[0][1], from: String(months[0][0]), to: String(months.at(-1)[0]) }
        : { each: months.map(([month, amount]) => `${month}: ${amount ?? '?'}`).join(', ') };
}

/** What the form opens with for a project that is on record. */
export const projectHeld = (project) => (project ? {
    currency: project.currency, starts_on: project.starts_on, months: String(project.months), rates_on: project.rates_on,
    lines: project.lines.map(({ amounts, ...line }) => ({ ...line, currency: line.currency === project.currency ? null : line.currency, cash_after_months: line.cash_after_months || null, ...spanOf(amounts) })),
    ...Object.fromEntries(CASES.flatMap((name) => {
        const one = project.cases?.[name];

        return one ? [...Object.entries(one.changes ?? {}).map(([kind, percent]) => [`${name}_${kind}`, percent]), [`${name}_later`, one.sales_later_months || null], [`${name}_why`, one.why]] : [];
    })),
    rate_percent: project.discount_rate?.percent, rate_source: project.discount_rate?.source, rate_on: project.discount_rate?.on,
} : {});

/** `3: 500, 4: 700` as the engine reads it. A month nobody knows is a question mark and stays unknown. */
const eachOf = (written) => Object.fromEntries(written.split(/[,\n،]+/).map((one) => one.split(':').map((piece) => piece.trim())).filter(([month]) => month !== '')
    .map(([month, amount]) => [month, amount === '?' || amount === undefined || amount === '' ? null : amount]));

/** What is sent for what stands in the form. A line that brings no key of its own is given one. */
export function projectOf(body, held = null) {
    const taken = new Set((body.lines ?? []).map(({ key }) => key).filter(Boolean));
    let next = 0;
    const keyOf = () => {
        do { next += 1; } while (taken.has(`line-${next}`));

        return `line-${next}`;
    };
    const cases = Object.fromEntries(CASES.map((name) => {
        const changes = said(Object.fromEntries(CHANGED.map((kind) => [kind, body[`${name}_${kind}`]])));

        return [name, said({ changes: Object.keys(changes).length > 0 ? changes : null, sales_later_months: body[`${name}_later`], why: body[`${name}_why`] })];
    }).filter(([, one]) => one.changes || one.sales_later_months));

    return said({
        currency: body.currency?.toUpperCase(), starts_on: body.starts_on, months: body.months, rates_on: held?.rates_on,
        discount_rate: body.rate_percent ? said({ percent: body.rate_percent, source: body.rate_source, on: body.rate_on }) : null,
        cases: Object.keys(cases).length > 0 ? cases : null,
        lines: (body.lines ?? []).map(({ each, amount, from, to, ...line }) => ({
            ...said(line), key: line.key ?? keyOf(), currency: (line.currency ?? body.currency)?.toUpperCase(),
            ...(each ? { amounts: eachOf(each) } : { amount, from: from ?? '0', to: to ?? from ?? '0' }),
        })),
    });
}
