/* Files, matches and things in the states no walk meets: a narrowing that does not answer, more than one page, an answer that was undone. */
import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { openPage } from '../../testing/openPage.mjs';
import { enterpriseCenter } from '../../testing/enterprise.mjs';
import { plain } from '../../testing/enterpriseViews.mjs';

const wrong = () => { throw new Error('it does not answer'); };
const at = '/enterprise/companies/7';
const both = (key, name) => ({ key, name, name_ar: `${name} بالعربية` });
const said = (text, key = 'x') => ({ key, text, text_ar: `ع ${text}` });
const word = (key, title) => ({ key, title: said(title) });
const open = (path, answers, rest = {}) => openPage(path, { answers: { '/enterprise/center': enterpriseCenter({ sources: { 7: 1 } }), ...answers }, ...rest });
const read = (page) => plain(page.text());

/* ── Files ── */

const sources = [5, 6].map((id) => ({ id, name: id === 5 ? 'Invented bank' : 'Invented till', kind: both('bank_account', 'Account at a bank'), currency: 'KWD', zone: 'Asia/Kuwait', covered_to: '2026-02-28', has_files: true }));
const aFile = (over = {}) => ({
    id: 9, name: 'march.csv', source: sources[0], kind: both('bank_lines', 'Lines of an account'), format: both('csv', 'Table (CSV)'), state: both('taken', 'Taken in'), why: null,
    rows: { read: 4, fresh: 4, changed: 0, same: 0, older: 0, refused: 0, gone: 0 }, from: '2026-03-01', to: '2026-03-31', account: null, looked: { by: 'Rana', at: '2026-04-01T08:00:00Z' }, taken: { by: 'Rana', at: '2026-04-01T09:00:00Z' }, undone: null, ...over,
});
const files = (over = {}) => ({ data: { files: [aFile()], next: null, sources, source_kinds: [both('bank_account', 'Account at a bank')], kinds: [both('bank_lines', 'Lines of an account')], accepts: ['.csv'], most_bytes: 1048576, most_rows: 100, ...over } });
const shapes = { [`${at}/files/shapes`]: { data: [] } };

test('a source whose files do not answer keeps the way back to all of them, and the next file can be brought', async () => {
    const page = await open('/enterprise/integrations/files?entity=7', { ...shapes, [`${at}/files`]: ({ query }) => (query.get('source') ? wrong() : files()) });
    await page.click('Invented bank');
    const text = read(page);
    page.close();

    assert.match(text, /Try again/);
    assert.match(text, /Every source/);
    assert.match(text, /Bring a file/);
    assert.match(text, /Taken in up to Feb 28, 2026/);
});

test('what is drawn of the files says that older ones are not in it, and says nothing where all of them are', async () => {
    const some = await open('/enterprise/integrations/files?entity=7', { ...shapes, [`${at}/files`]: files({ next: 9 }) });
    const all = await open('/enterprise/integrations/files?entity=7', { ...shapes, [`${at}/files`]: files() });
    const [partly, whole] = [read(some), read(all)];
    some.close();
    all.close();

    assert.match(partly, /Only the 1 files shown so far are drawn and counted/);
    assert.doesNotMatch(whole, /shown so far/);
});

test('a table whose columns nobody explained says so where the kinds of table do not come, and they can be asked for again', async () => {
    const told = { ...aFile({ state: both('looked', 'Waits for you'), taken: null }), dataset: null, may_read: true, digest: null, kept_until: null, may: ['let_go', 'shape'], because: null, undone_because: null, given: {}, asked: [], accounts: [], statements: [], seen: null, sample: null,
        findings: [{ code: 'shape_needed', level: 'stops', text: 'Say once what the columns mean.', text_ar: 'حدّد معنى الأعمدة.' }], table: { headings: ['Date'], rows: [['03/04/2026']] }, shape: { proposal: null, open: [], days: [], amounts: [], headings_at: 1, left_out: [], used: null } };
    const page = await open('/enterprise/integrations/files/9?entity=7', { [`${at}/files/9`]: { data: told }, [`${at}/files`]: wrong });
    const text = read(page);
    page.close();

    assert.match(text, /Say once what the columns mean\./);
    assert.match(text, /Try again/);
});

/* ── Matches and things ── */

const part = (id, name, origin) => ({ id, hidden: false, origin: said(origin), calls: said(`Order o${id}`), name, seen_at: '2026-12-20T08:00:00Z', is_there: true, link: null, values: [] });
const match = (id, over = {}) => ({
    id, kind: 'order', state: word('proposed', 'Waiting for an answer'), rule: word('same_reference', 'The same reference'), sureness: word('weak', 'Weak'), worth: { state: 'ok', value: '120.000', currency: 'KWD', decimals: 3 },
    asked_at: '2026-12-20T08:00:00Z', thing: 40 + id, name: said('Order of spring'), lock_version: 3, may_decide: true, ours: [part(11, 'Order of spring', 'Store of invention')], theirs: [part(12, 'Spring', 'Second store')],
    for: [{ code: 'same_reference', title: said('One reference'), ours: 'REF-77', theirs: 'REF-77', percent: null }], against: [], ...over,
});
const meta = { page: 1, last_page: 1, total: 1, kinds: [{ key: 'order', title: said('Orders'), open: 1 }], sureness: [{ key: 'weak', title: said('Weak') }] };

test('questions whose narrowing does not answer keep what they are narrowed by', async () => {
    const page = await open('/enterprise/matches?entity=7&sureness=weak', { [`${at}/matches`]: wrong });
    const text = read(page);
    page.close();

    assert.match(text, /Try again/);
    assert.match(text, /How sure/);
    assert.match(text, /Look again now/);
});

test('an answer that was undone is not told as one that can be taken back', async () => {
    const at1 = async (state, title) => {
        const page = await open('/enterprise/matches/1?entity=7', { [`${at}/matches/1`]: { data: { ...match(1, { state: word(state, title) }), other_thing: null, touches: null } } });
        const text = read(page);
        page.close();

        return text;
    };

    assert.match(await at1('linked', 'Linked'), /This question has its answer/);
    const undone = await at1('undone', 'Undone');
    assert.match(undone, /Undone/);
    assert.doesNotMatch(undone, /This question has its answer/);
});

test('the question in hand beside a thing says how sure it is and by which rule it is asked', async () => {
    const thing = { id: 41, kind: 'order', name: said('Order of spring'), lock_version: 3, joined_into: null, view: null, questions: [match(1)], changes: [],
        parts: [{ ...part(11, 'Order of spring', 'Store of invention'), rule: word('first_told', 'First seen here'), sureness: word('certain', 'Certain'), since: '2026-12-20T08:00:00Z' }] };
    const page = await open('/enterprise/things/41?entity=7', { [`${at}/things/41`]: { data: thing } });
    const text = read(page);
    page.close();

    assert.match(text, /Weak/);
    assert.match(text, /The same reference/);
});

test('what a question rests on is written where neither name says it, and kept for the ear where a name does', async () => {
    const named = { code: 'like_name', title: said('Similar name'), ours: 'Order of spring', theirs: 'Spring', percent: 80 };
    const page = await open('/enterprise/matches?entity=7', { [`${at}/matches`]: { data: [match(1, { for: [...match(1).for, named] })], meta } });
    const lines = page.all('span').filter((one) => String(one.props?.class ?? '').includes('lines__what')).map((one) => String(one.props.class).includes('sr-only'));
    page.close();

    // In hand and in its row alike: the reference is written, the names are not written again.
    assert.deepEqual(lines, [false, true, false, true]);
});

/* ── Connecting ── */

const CONNECT = JSON.parse(readFileSync(new URL('../../testing/enterpriseConnect.json', import.meta.url), 'utf8'));
const connecting = Object.fromEntries(Object.entries(CONNECT).filter(([key]) => /^[a-z]/.test(key) && key !== 'view').map(([key, answer]) => [`${at}/${key.split('?')[0]}`, answer]));

test('whoever looks for what a provider tells reads it in the row that was found', async () => {
    const one = CONNECT.connectors.data.find(({ datasets }) => datasets.length > 3);
    const sought = one.datasets.at(-1).name;
    const page = await open(`/enterprise/integrations/catalogue?entity=7&search=${encodeURIComponent(sought)}`, connecting);
    const text = read(page);
    page.close();

    assert.ok(text.includes(plain(sought)), sought);
});

test('the address a provider leads back to is there where nobody wrote down how the right is given', async () => {
    const { data } = CONNECT['connectors/shape_shop'];
    const connector = { data: { ...data, connect: { ...data.connect, how: null, how_ar: null, way_back: 'https://control.example/enterprise/connect/back' } } };
    const page = await open('/enterprise/integrations/catalogue/shape_shop?entity=7', { ...connecting, [`${at}/connectors/shape_shop`]: connector });
    const text = read(page);
    page.close();

    assert.match(text, /control\.example\/enterprise\/connect\/back/);
});
