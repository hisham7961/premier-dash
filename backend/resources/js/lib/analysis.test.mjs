/*
 * How an answer becomes a table.
 *
 * The engine sends figures keyed by identifier and describes them separately, in
 * `meta.definitions`. Everything a reader sees above a column — its name in their language,
 * whether it is money, how many decimals, whether it can be sorted — comes from that
 * description. When the two were passed around separately and only one of them reached this
 * module, every analytical table in the product silently fell back to printing `revenue` and
 * `margin_percent` as headings, with money as a bare integer. These tests hold that join.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};

const {
    metricColumns, metricKind, decimalsFor, totalIsASum, rowLabel,
    figuresThatStayNet, figuresOnAnotherBasis,
} = await import('./analysis.js');

const meta = {
    currency: 'KWD',
    currency_decimals: 3,
    definitions: [
        {
            id: 'revenue',
            label: 'Revenue',
            label_ar: 'الإيراد',
            value_type: 'money',
            sortable: true,
            totals_by_sum: true,
        },
        {
            id: 'margin_percent',
            label: 'Gross margin',
            label_ar: 'هامش الربح',
            value_type: 'percent',
            sortable: true,
            totals_by_sum: false,
        },
    ],
};

const result = { metrics: ['revenue', 'margin_percent'], rows: [], totals: {} };

test('a column is named by the definition the engine sent with the answer', () => {
    const [revenue, margin] = metricColumns(result, meta, 'en');

    assert.equal(revenue.label, 'Revenue');
    assert.equal(margin.label, 'Gross margin');
});

test('the reader gets their own language', () => {
    const [revenue] = metricColumns(result, meta, 'ar');

    assert.equal(revenue.label, 'الإيراد');
});

test('a metric the server did not describe falls back to its identifier, not to nothing', () => {
    const [column] = metricColumns({ metrics: ['unknown_metric'] }, meta, 'en');

    assert.equal(column.label, 'unknown_metric');
    assert.equal(column.kind, 'count');
});

test('money and percent are told apart, because they are rendered differently', () => {
    const [revenue, margin] = metricColumns(result, meta, 'en');

    assert.equal(revenue.kind, 'money');
    assert.equal(margin.kind, 'percent');
    assert.equal(decimalsFor({ value: '1.000' }, meta.definitions[0], 3), 3);
    assert.equal(decimalsFor({ value: '40.17' }, meta.definitions[1], 3), 2);
});

test('a ratio says it was not added up', () => {
    assert.equal(totalIsASum(meta.definitions[0]), true);
    assert.equal(totalIsASum(meta.definitions[1]), false);
});

test('definitions are read from meta even when the answer carries none of its own', () => {
    assert.equal(metricKind({ value_type: 'quantity' }), 'quantity');
    // The answer envelope has no `meta` of its own: this is exactly the shape every page
    // passes, and the one that used to lose the definitions.
    assert.equal(metricColumns(result, meta, 'en')[0].definition.id, 'revenue');
});

/*
 * A grouping whose values are codes.
 *
 * Most groupings carry a name the business wrote: a company, a customer, a product. A few
 * carry a code the accounting system chose — `collected`, `zero_or_exempt`, `unknown` — and
 * a table headed with one of those is a table a reader has to decode. The engine sends the
 * words for exactly those dimensions; these tests hold that they are used, in the reader's
 * language, and that a named grouping is left alone.
 */
const taxMeta = {
    engine: {
        dimension_values: {
            tax_direction: {
                collected: { en: 'Collected from customers', ar: 'محصَّلة من العملاء' },
                paid: { en: 'Paid to suppliers', ar: 'مدفوعة للموردين' },
            },
        },
    },
};

test('a coded grouping is printed as words, in the reader\'s language', () => {
    const row = { labels: { tax_direction: 'collected' } };

    assert.equal(rowLabel(row, { meta: taxMeta, locale: 'en' }), 'Collected from customers');
    assert.equal(rowLabel(row, { meta: taxMeta, locale: 'ar' }), 'محصَّلة من العملاء');
});

test('a code the engine sent no word for is printed as it stands', () => {
    // Better an identifier on screen than a blank cell: the row still has figures in it.
    const row = { labels: { tax_direction: 'withheld' } };

    assert.equal(rowLabel(row, { meta: taxMeta, locale: 'ar' }), 'withheld');
});

test('a country is named in the language of the page, and by the name of the books where nothing else is known', () => {
    const row = { keys: { country: 'AE' }, labels: { country: 'United Arab Emirates' } };
    assert.equal(rowLabel(row, { locale: 'ar' }), 'الإمارات العربية المتحدة');
    assert.equal(rowLabel(row, { locale: 'en' }), 'United Arab Emirates');
    assert.equal(rowLabel({ keys: { country: '7' }, labels: { country: 'Kuwait' } }, { locale: 'ar' }), 'Kuwait');
    assert.equal(rowLabel({ keys: { country: null }, labels: { country: null } }, { locale: 'ar', unnamed: 'none' }), 'none');
});

test('a grouping that carries a real name is never looked up', () => {
    const row = { labels: { customer: 'collected' } };

    assert.equal(rowLabel(row, { meta: taxMeta, locale: 'ar' }), 'collected');
    assert.equal(rowLabel({ labels: { company: 'Cedarline' } }, { meta, locale: 'ar' }), 'Cedarline');
});


/*
 * Which figures the tax switch cannot move.
 *
 * Only revenue and the invoiced total have a gross sibling recorded against them in Odoo.
 * Everything else a reader may put beside them — an average order value, a margin, a profit,
 * a discount — is computed from net columns and cannot follow the switch. The table that
 * results is not wrong, but it holds two bases at once and said so nowhere, which is the one
 * way a correct figure still misleads.
 */
const netRevenue = {
    id: 'revenue',
    label: 'Revenue (orders)',
    label_ar: 'الإيراد (حسب أوامر البيع)',
    tax_basis: 'net',
    responds_to_tax_switch: true,
};
const aov = {
    id: 'average_order_value',
    label: 'Average order value',
    label_ar: 'متوسط قيمة الطلب',
    tax_basis: 'net',
    responds_to_tax_switch: false,
};
const marginPct = {
    id: 'margin_percent',
    label: 'Gross margin (orders)',
    label_ar: 'هامش الربح (حسب أوامر البيع)',
    tax_basis: 'net',
    responds_to_tax_switch: false,
};
const stockValue = {
    id: 'inventory_value',
    label: 'Inventory value',
    label_ar: 'قيمة المخزون',
    tax_basis: 'none',
    responds_to_tax_switch: false,
};
const grossRevenue = {
    id: 'revenue_incl_tax',
    label: 'Revenue including tax',
    label_ar: 'الإيراد شاملاً الضريبة',
    tax_basis: 'gross',
    responds_to_tax_switch: false,
};

test('on the net reading nothing is named where every figure IS net', () => {
    /*
     * The title of this case used to be "nothing is named, because nothing disagrees", and
     * the function it guarded returned an empty list on the net reading whatever it was
     * given — the early return was `if (tax === 'excluding') return []`. The assertion
     * passed for the right reason here, because all three of these figures are net, and so
     * it read as a statement about the net reading rather than about agreement. It was the
     * only thing standing over a disclosure that fired in one direction only, and the case
     * below is the one it never covered.
     *
     * Narrowed to what it actually proves, and joined by its mirror.
     */
    assert.deepEqual(figuresThatStayNet([netRevenue, aov, marginPct], 'excluding', 'en'), []);
    assert.deepEqual(figuresOnAnotherBasis([netRevenue, aov, marginPct], 'excluding', 'en'), {
        staysNet: [],
        staysGross: [],
    });
});

test('a gross figure beside net ones is named on the net reading', () => {
    /*
     * The case that was never disclosed in any presentation. `invoiced_over_time` prints a
     * collected share measured against the tax-inclusive invoiced total beside net figures,
     * on the default `excluding` reading: divide one by the other and the answer does not
     * match the column, and nothing said why.
     */
    assert.deepEqual(figuresOnAnotherBasis([netRevenue, grossRevenue, aov], 'excluding', 'en'), {
        staysNet: [],
        staysGross: ['Revenue including tax'],
    });

    // And in Arabic, which is this product's default language.
    assert.deepEqual(
        figuresOnAnotherBasis([netRevenue, grossRevenue], 'excluding', 'ar').staysGross,
        ['الإيراد شاملاً الضريبة'],
    );
});

test('disagreement is named from whichever side the answer is presented on', () => {
    // Gross reading: the net figures are the odd ones out. Net reading: the gross one is.
    const mixed = [netRevenue, grossRevenue, aov, marginPct];

    const onGross = figuresOnAnotherBasis(mixed, 'including', 'en');
    assert.deepEqual(onGross.staysNet, ['Average order value', 'Gross margin (orders)']);
    assert.deepEqual(onGross.staysGross, [], 'a gross figure is not odd under a gross reading');

    const onNet = figuresOnAnotherBasis(mixed, 'excluding', 'en');
    assert.deepEqual(onNet.staysGross, ['Revenue including tax']);
    assert.deepEqual(onNet.staysNet, [], 'a net figure is not odd under a net reading');
});

test('a figure tax never enters is named on neither side', () => {
    // Stock valued at cost has no reading to be missing, in either direction.
    for (const presentation of ['excluding', 'including', 'tax_only', 'breakdown']) {
        const named = figuresOnAnotherBasis([stockValue], presentation, 'en');
        assert.deepEqual(named, { staysNet: [], staysGross: [] }, presentation);
    }
});

test('under a gross reading the figures that stayed net are named', () => {
    assert.deepEqual(figuresThatStayNet([netRevenue, aov, marginPct], 'including', 'en'), [
        'Average order value',
        'Gross margin (orders)',
    ]);
});

test('revenue followed the switch, so it is not among them', () => {
    assert.equal(figuresThatStayNet([netRevenue, aov], 'including', 'en').includes('Revenue (orders)'), false);
});

test('a figure tax never enters is not named either', () => {
    // Stock valued at cost has no gross reading to be missing. Naming it would imply one.
    assert.deepEqual(figuresThatStayNet([stockValue, grossRevenue], 'including', 'en'), []);
});

test('the tax-only and breakdown readings carry the same caveat', () => {
    // Three of the four settings move revenue off the net column; only `excluding` does not.
    for (const presentation of ['including', 'tax_only', 'breakdown']) {
        assert.deepEqual(
            figuresThatStayNet([netRevenue, aov], presentation, 'en'),
            ['Average order value'],
            presentation + ' should carry the caveat',
        );
    }
});

test('an Arabic reader is given the Arabic labels', () => {
    assert.deepEqual(figuresThatStayNet([netRevenue, aov, marginPct], 'including', 'ar'), [
        'متوسط قيمة الطلب',
        'هامش الربح (حسب أوامر البيع)',
    ]);
});

test('a figure the catalogue has not described yet is skipped, not crashed on', () => {
    // The page looks each chosen id up in the catalogue, and a lookup can miss.
    assert.deepEqual(figuresThatStayNet([undefined, null, aov], 'including', 'en'), ['Average order value']);
    assert.deepEqual(figuresThatStayNet(undefined, 'including', 'en'), []);
});
