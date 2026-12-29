/*
 * An address that names an entity the companies at the top do not show.
 *
 * What must never happen is that the page opens on another company without a word: the figures would
 * be somebody else's under a link that was about this one. And a record the reader holds must not be
 * called missing because of what happens to be chosen at the top.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { legalEntities } from '../testing/legal.mjs';
import { openPage } from '../testing/openPage.mjs';

const COMPANIES = [{ id: 1, name: 'Harbour Trading' }, { id: 2, name: 'Saltmarsh Trading' }];
const linked = (company, over = {}) => [{ id: company, company_id: company, company_name: `Books ${company}`, link_state: 'verified', ...over }];
const HARBOUR = { id: 11, name: 'Harbour Trading W.L.L.', company_links: linked(1) };
const SALTMARSH = { id: 12, name: 'Saltmarsh Trading W.L.L.', company_links: linked(2) };

/** The list as the server gives it: the entities of the companies asked for, or the one asked for by its number. */
const server = (known, always = []) => ({ query }) => {
    const [one, companies] = [query.getAll('entities[]').map(Number), query.getAll('companies[]').map(Number)];
    const rows = known.filter((row) => (one.length > 0 ? one.includes(row.id)
        : always.includes(row.id) || row.company_links.some((link) => companies.includes(link.company_id))));

    return rows.length > 0 ? legalEntities(...rows) : { ...legalEntities(), data: [] };
};

/** Opens an address while only the first company is chosen at the top, and says what was asked. */
async function open(path, known, { always = [], ...options } = {}, look = () => {}) {
    const answers = {
        '/legal/entities': server(known, always),
        '/analytics/metrics': { data: [], meta: {} },
        ...Object.fromEntries([11, 12, 13].map((id) => [`/legal/entities/${id}/tax-position`, new Response('{"message":"Not this test’s business."}', { status: 403 })])),
        ...options.answers,
    };
    const page = await openPage(path, { companies: COMPANIES, selected: [1], ...options, answers });

    try {
        await look(page);

        return {
            text: page.text(),
            where: page.where(),
            positions: page.asked.filter((one) => one.path.endsWith('/tax-position')).map((one) => [one.path.split('/')[3], one.query.getAll('companies[]').join()]),
            lists: page.asked.filter((one) => one.path === '/legal/entities').map((one) => one.query.getAll('entities[]').join()),
        };
    } finally {
        page.close();
    }
}

test('one of its companies comes into view, and nothing is asked about another entity first', async () => {
    const { positions, lists } = await open('/legal/tax-position?entity=12', [HARBOUR, SALTMARSH], {}, (page) => {
        assert.deepEqual(page.companies(), [2]);
        assert.deepEqual(page.toasts(), ['Now showing Saltmarsh Trading']);
    });

    assert.deepEqual(positions, [['12', '2']]);
    assert.deepEqual(lists, ['', '12', ''], 'the list, the entity by its number, and the list with it');
});

test('what is already on show moves nothing and is asked for once', async () => {
    const { positions, lists } = await open('/legal/tax-position?entity=11', [HARBOUR, SALTMARSH], {}, (page) => {
        assert.deepEqual([page.companies(), page.toasts()], [[1], []]);
    });

    assert.deepEqual([positions, lists], [[['11', '1']], ['']]);
});

test('a company the reader cannot open is not answered for by another one', async () => {
    for (const path of ['/legal/tax-position?entity=99', '/legal/audit?company=7', '/legal/cases/5?entity=99']) {
        const { text, positions } = await open(path, [HARBOUR, SALTMARSH], {}, (page) => {
            assert.deepEqual([page.companies(), page.toasts()], [[1], []], path);
            assert.deepEqual(page.asked.filter(({ path: asked }) => /audit|cases/.test(asked)), [], `${path} asked for a record of nobody on show`);
        });
        assert.match(text, /This link is about a company you cannot open/, path);
        assert.doesNotMatch(text, /Harbour Trading W\.L\.L\./, path);
        assert.deepEqual(positions, [], path);
    }

    const { text } = await open('/legal/tax-position?entity=99', [HARBOUR], { locale: 'ar' });
    assert.match(text, /هذا الرابط عن شركة لا يمكنك فتحها/);
});

test('from there the reader goes on to their own companies', async () => {
    const { where, positions } = await open('/legal/tax-position?entity=99&view=x', [HARBOUR], {}, (page) => page.click('Show my companies'));

    assert.deepEqual([where.query, positions], [{ view: 'x' }, [['11', '1']]]);
});

test('an entity recorded since the list was read is found, and moves nothing', async () => {
    const planned = { id: 13, name: 'New Holding', kind: 'planned', company_links: [] };
    let recorded = false;
    const known = [HARBOUR, planned];
    const answers = { '/legal/entities': (request) => server(recorded || request.query.has('entities[]') ? known : [HARBOUR], recorded ? [13] : [])((recorded ||= request.query.has('entities[]'), request)) };

    const { positions } = await open('/legal/tax-position?entity=13', known, { answers }, (page) => assert.deepEqual([page.companies(), page.toasts()], [[1], []]));
    assert.deepEqual(positions, [['13', '1']]);
});

test('a company that is linked and not yet verified brings nothing into view', async () => {
    const claimed = { ...SALTMARSH, company_links: linked(2, { link_state: 'proposed' }) };
    const { text } = await open('/legal/tax-position?entity=12', [HARBOUR, claimed], {}, (page) => assert.deepEqual(page.companies(), [1]));

    assert.match(text, /This link is about a company you cannot open/);
});

test('the books of a company open on the entity they are of', async () => {
    const busy = new Response('{"message":"The server is busy."}', { status: 503 });

    for (const [selected, moved, said] of [[[1, 2], [1, 2], []], [[1], [2], ['Now showing Saltmarsh Trading']]]) {
        const answers = { '/legal/entities/12/books-audit': busy.clone() };
        const { text } = await open('/legal/audit?company=2', [HARBOUR, SALTMARSH], { selected, answers }, (page) => {
            assert.deepEqual([page.companies(), page.toasts()], [moved, said]);
            assert.deepEqual(page.asked.filter(({ path }) => path.endsWith('/books-audit')).map(({ path, query }) => [path, query.get('company_id')]), [['/legal/entities/12/books-audit', '2']]);
        });
        assert.doesNotMatch(text, /cannot open/);
    }
});

test('a list drops the name once other companies are chosen, and a record gives way to the register of the company chosen', async () => {
    const choose = (page) => page.choose([1]);

    const list = await open('/legal/tax-position?entity=12&view=x', [HARBOUR, SALTMARSH], { selected: [2] }, choose);
    assert.deepEqual([list.where.query, list.positions], [{ view: 'x' }, [['12', '2'], ['11', '1']]]);

    const gone = () => new Response('{"message":"That does not exist."}', { status: 404 });
    const answers = Object.fromEntries([11, 12].flatMap((id) => ['', '/history'].map((more) => [`/legal/entities/${id}/cases/5${more}`, gone])));
    const record = await open('/legal/cases/5?entity=12', [HARBOUR, SALTMARSH], { selected: [2], answers: { ...answers, '/legal/entities/11/cases': gone } }, async (page) => {
        await choose(page);
        const asked = page.asked.map(({ path }) => path);
        assert.ok(asked.includes('/legal/entities/12/cases/5'));
        assert.ok(!asked.includes('/legal/entities/11/cases/5'), 'the number of one company is not asked of another');
    });
    assert.deepEqual([record.where.path, record.where.query], ['/legal/cases', {}]);
});

test('a list that cannot be read is said to be so by the page', async () => {
    const answers = { '/legal/entities': new Response('{"message":"The server is busy."}', { status: 500 }) };
    const { text } = await open('/legal/tax-position?entity=12', [HARBOUR], { answers });

    assert.match(text, /Try again/);
    assert.doesNotMatch(text, /cannot open/);
});
