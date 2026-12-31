/*
 * The source block on the six 360° record pages.
 *
 * V3 §21–§25 ask each record view to name the company and the connected Odoo account it came
 * out of. All six pages build that block with the same `sourceFacts` computed, and the logic
 * is written out in each page rather than imported, because the only shared JavaScript module
 * this change was permitted to touch is the dictionary. Six copies is six chances for one to
 * drift, so the copies themselves are what is tested here: the computed is lifted out of each
 * single-file component and run, rather than being re-implemented in the test, which would
 * only assert that the test agrees with itself.
 *
 * `computed` is handed back as the identity function, so the expression under test is a plain
 * thunk; `t`, `formatList` and `locale` are stubbed so the assertions are about the branching
 * and not about Intl.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

import { openPage } from '../testing/openPage.mjs';
import en from '../i18n/en.js';
import ar from '../i18n/ar.js';

const PAGES = dirname(fileURLToPath(import.meta.url));

/*
 * The file that draws the record → the name of the record variable its computed reads, as a path from this directory.
 *
 * Five of these records are now drawn by a part of their own under `components/records`, because the same record
 * stands at its own address and beside its register, and a record drawn twice would be two chances to say a different
 * thing. The page at the address carries only the address and the states of the request. What is tested is unchanged:
 * wherever the record is drawn, it names the company and the connected account it came out of.
 */
const SUBJECTS = {
    '../components/records/OrderRecord.vue': 'order',
    '../components/records/InvoiceRecord.vue': 'invoice',
    '../components/records/PaymentRecord.vue': 'payment',
    '../components/records/PurchaseOrderRecord.vue': 'order',
    '../components/records/DeliveryRecord.vue': 'shipment',
    'ProductDetailPage.vue': 'product',
    'CustomerDetailPage.vue': 'customer',
    'SupplierDetailPage.vue': 'supplier',
};

const OPENING = 'const sourceFacts = computed(() => {';

/** The computed, exactly as the page ships it, as a callable function. */
function sourceFactsOf(page) {
    const source = readFileSync(join(PAGES, page), 'utf8');
    const start = source.indexOf(OPENING);

    assert.notEqual(start, -1, `${page} has no sourceFacts computed, so it names no source at all`);

    const end = source.indexOf('\n});\n', start);
    assert.notEqual(end, -1, `${page}'s sourceFacts computed is not closed as expected`);

    const snippet = source.slice(start, end + '\n});'.length);
    const subject = SUBJECTS[page];

    /*
     * Both shapes the computed is written in: a page holds the record in a ref of its own name, a record part takes it
     * as a prop. The same expression is handed both, so neither form needs rewriting to be tested.
     */
    // eslint-disable-next-line no-new-func
    const build = new Function(
        'computed',
        't',
        'formatList',
        'locale',
        'props',
        subject,
        `${snippet}\nreturn sourceFacts();`,
    );

    return (record) =>
        build(
            (fn) => fn,
            (key) => key,
            (items) => items.join(' | '),
            { value: 'en' },
            { [subject]: record },
            { value: record },
        );
}

for (const page of Object.keys(SUBJECTS)) {
    const built = sourceFactsOf(page);

    /*
     * The source rows proper. `ProductDetailPage.vue` appends V3 §25's "selling companies",
     * which is derived from order lines rather than from the `source` block and is drawn even
     * when the answer is none — so it is dropped here and asserted on its own below. Everything
     * in this loop is about the block every record detail shares.
     */
    const sourceFacts = (record) => built(record).filter((row) => row.key !== 'selling');

    test(`${page} names one company and the account beside it`, () => {
        const rows = sourceFacts({
            source: {
                companies: [{ id: 1, name: 'Premier Kuwait' }],
                connection: { id: 7, name: 'Main account' },
                connection_unavailable_reason: null,
                connection_matches_company: false,
            },
        });

        assert.deepEqual(rows, [
            { key: 'company', label: 'recordSource.company', value: 'Premier Kuwait' },
            { key: 'connection', label: 'recordSource.connection', value: 'Main account' },
        ]);
    });

    test(`${page} says companies in the plural where there are several`, () => {
        const rows = sourceFacts({
            source: {
                companies: [{ id: 1, name: 'Premier Kuwait' }, { id: 2, name: 'Premier Dubai' }],
                connection: { id: 7, name: 'Main account' },
                connection_unavailable_reason: null,
                connection_matches_company: false,
            },
        });

        assert.equal(rows[0].label, 'recordSource.companies');
        assert.equal(rows[0].value, 'Premier Kuwait | Premier Dubai');
    });

    /* One account, one company, one name: a document does not state its own filing twice. */
    test(`${page} does not print the same name twice`, () => {
        const rows = sourceFacts({
            source: {
                companies: [{ id: 1, name: 'Premier Group' }],
                connection: { id: 7, name: 'Premier Group' },
                connection_unavailable_reason: null,
                connection_matches_company: true,
            },
        });

        assert.deepEqual(rows, [
            { key: 'company', label: 'recordSource.company', value: 'Premier Group' },
        ]);
    });

    /*
     * The disclosure case. An account outside the reader's grant is served as a null name with
     * a reason, and the page must draw nothing for it — not an empty line, not the reason code,
     * and certainly not a placeholder that invites the reader to think a name was lost.
     */
    test(`${page} draws no account line where the server named none`, () => {
        const rows = sourceFacts({
            source: {
                companies: [{ id: 1, name: 'Premier Kuwait' }],
                connection: null,
                connection_unavailable_reason: 'not_permitted',
                connection_matches_company: false,
            },
        });

        assert.deepEqual(rows, [
            { key: 'company', label: 'recordSource.company', value: 'Premier Kuwait' },
        ]);
    });

    /* A product Odoo shares across a whole account has no company of its own. */
    test(`${page} names the account alone where there is no company`, () => {
        const rows = sourceFacts({
            source: {
                companies: [],
                connection: { id: 7, name: 'Main account' },
                connection_unavailable_reason: null,
                connection_matches_company: false,
            },
        });

        assert.deepEqual(rows, [
            { key: 'connection', label: 'recordSource.connection', value: 'Main account' },
        ]);
    });

    /* An older payload, or a page rendered before the record loaded, is not a crash. */
    test(`${page} survives a payload with no source at all`, () => {
        assert.deepEqual(sourceFacts({}), []);
        assert.deepEqual(sourceFacts(null), []);
    });

    test(`${page} renders the rows inside the facts block`, () => {
        const source = readFileSync(join(PAGES, page), 'utf8');

        /*
         * The source is metadata and belongs among the facts the record already draws, not in a card of its own. So the
         * rows are spread into a list of facts, and that very list is the one `RecordFacts` is given.
         */
        const lists = [...source.matchAll(/const (\w+) = computed\(\(\) => \[((?:(?!\bcomputed\()[\s\S])*?)\n\](?:\.filter\([^\n]*\))?\);/g)]
            .filter(([, , body]) => body.includes('...sourceFacts.value'))
            .map(([, name]) => name);
        assert.equal(lists.length, 1, `${page} computes the source facts but puts them in no list of facts`);

        const drawn = [...source.matchAll(/<RecordFacts :facts="(\w+)"/g)].map(([, name]) => name);
        assert.ok(drawn.includes(lists[0]), `${page} never draws the facts its source stands among`);
    });
}

/* The five records that are parts of their own say all of this only where their page draws them, with the record it read. */
for (const [name, held] of Object.entries({ Order: 'order', Invoice: 'invoice', Payment: 'payment', PurchaseOrder: 'order', Delivery: 'shipment' })) {
    test(`${name}DetailPage.vue draws the one part of its record`, () => {
        const source = readFileSync(join(PAGES, `${name}DetailPage.vue`), 'utf8');

        assert.match(source, new RegExp(`import ${name}Record from '../components/records/${name}Record\\.vue'`));
        assert.match(source, new RegExp(`<${name}Record v-else :${held}="${held}" />`), `${name}DetailPage.vue shows nothing of the record it read`);
    });
}

for (const [address, name] of Object.entries({ orders: 'order', invoices: 'invoice', payments: 'payment', 'purchase-orders': 'purchase-order', deliveries: 'delivery' })) {
    test(`/${address}/:id opened shows the record and the company and account it came out of`, async () => {
        const answer = JSON.parse(readFileSync(new URL(`../../../../tools/screens/fixtures/${name}.json`, import.meta.url), 'utf8'));
        const { id, number, source } = answer.data;
        const page = await openPage(`/${address}/${id}`, { answers: { [`/${address}/${id}`]: answer }, otherwise: () => new Response('{}', { status: 500 }) });
        try {
            const text = page.text();
            for (const said of [`\n${number}\n`, `\nCompany\n${source.companies[0].name}\n`, `\nOdoo connection\n${source.connection.name}\n`]) assert.ok(text.includes(said), said.trim());
        } finally {
            page.close();
        }
    });
}

/*
 * The company label is chosen by a ternary, so the literal-key scan in `i18n.test.mjs` cannot
 * see either half of it. Both are named here, in both languages, or the facts block would read
 * a raw dotted key where a label belongs.
 */
test('both languages can label a source company and an account', () => {
    for (const key of ['company', 'companies', 'connection']) {
        assert.equal(typeof en.recordSource[key], 'string', `no English label for recordSource.${key}`);
        assert.equal(typeof ar.recordSource[key], 'string', `no Arabic label for recordSource.${key}`);
        assert.notEqual(
            ar.recordSource[key],
            en.recordSource[key],
            `recordSource.${key} is the English phrase on the Arabic page`,
        );
    }
});

/*
 * V3 §25's selling companies, which only the product detail draws.
 *
 * Three answers have to stay apart: the companies that sell it, "none yet", and "withheld".
 * A blank where the reader lacks `sales.view` would read as "nobody sells it", which is a
 * different and false statement about the owner's business.
 */
{
    const sourceFacts = sourceFactsOf('ProductDetailPage.vue');

    const shared = {
        companies: [],
        connection: { id: 7, name: 'Main account' },
        connection_unavailable_reason: null,
        connection_matches_company: false,
    };

    test('the product detail names the companies that sell it', () => {
        const rows = sourceFacts({
            source: shared,
            selling_companies: [{ id: 1, name: 'Premier Kuwait' }, { id: 2, name: 'Premier Dubai' }],
            selling_companies_unavailable_reason: null,
        });

        const selling = rows.find((row) => row.key === 'selling');
        assert.ok(selling, 'the selling row is drawn');
        assert.equal(selling.label, 'recordSource.sellingCompanies');
        assert.equal(selling.value, 'Premier Kuwait | Premier Dubai');
    });

    test('the product detail says so when no company has sold it', () => {
        const rows = sourceFacts({
            source: shared,
            selling_companies: [],
            selling_companies_unavailable_reason: null,
        });

        assert.equal(
            rows.find((row) => row.key === 'selling').value,
            'recordSource.sellingCompaniesNone',
        );
    });

    test('the product detail keeps withheld apart from none', () => {
        const rows = sourceFacts({
            source: shared,
            selling_companies: [],
            selling_companies_unavailable_reason: 'not_permitted',
        });

        assert.equal(
            rows.find((row) => row.key === 'selling').value,
            'recordSource.sellingCompaniesWithheld',
        );
    });
}

test('RecordFacts prints the label and the value of every fact it is given', () => {
    const source = readFileSync(join(PAGES, '../components/records/RecordFacts.vue'), 'utf8');

    assert.match(source, /<dl class="facts">\s*<div v-for="fact in said" :key="fact\.key">\s*<dt>\{\{ fact\.label \}\}<\/dt>/);
    assert.match(source, /<bdi v-else>\{\{ fact\.value \}\}<\/bdi>/);
});
