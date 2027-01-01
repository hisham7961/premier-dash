/* Who the company is: what its pages propose, what a person decides on them, and what they never conclude. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const change = (name, over) => { const said = fixture(name); return { ...said, data: { ...said.data, ...over(said.data) } }; };
const none = { data: [], meta: { total: 0, page: 1, pages: 1, last_page: 1, per_page: 50 } };
const choices = (may) => change('profile-choices', () => ({ may }));
const ALL = { profile: true, assets: true };
const at = '/strategy/companies/7';
const open = (path, answers = {}, { may = ALL, ...over } = {}) => openPage(path, {
    companies: [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }], selected: [1],
    answers: { '/strategy/center/companies': strategyCompanies(), [`${at}/profile/choices`]: choices(may), [`${at}/profile`]: fixture('profile'), ...answers }, ...over,
});
const sent = (view, end) => view.asked.filter(({ path, method }) => method !== 'GET' && path.endsWith(end));

test('two sources that disagree stand beside one another, and one press decides between them', async () => {
    const view = await open('/strategy/knowledge?entity=7&state=conflicts', { [`${at}/facts`]: fixture('facts-conflicts'), [`POST ${at}/facts/decisions`]: { data: { done: [16], refused: [] } } });
    const text = view.text();

    assert.match(text, /Premium/);
    assert.match(text, /With the market/);
    assert.match(text, /Stated by the company/);
    assert.equal(view.asked.find(({ path }) => path === `${at}/facts`).query.get('state'), 'conflicts');
    await view.click(view.all('button').map((one) => one.props['aria-label']).find((label) => label?.startsWith('This is right:') && /With the market/.test(label)));
    assert.deepEqual(sent(view, '/facts/decisions').map(({ body }) => body.decisions), [[{ id: 16, is_so: true }]]);
    view.close();
});

test('a version is made by the seal of what was read, and a seal that is late is said', async () => {
    const answers = { [`${at}/profile/draft`]: fixture('profile-draft'), [`${at}/profile/versions`]: fixture('profile-versions'), [`POST ${at}/profile/versions`]: { data: { version: 2 } } };
    const view = await open('/strategy/knowledge?entity=7&tab=version', answers);
    await view.click('Make the version');
    await view.fill('Note', 'After the fair');
    await view.click('Make the version');

    assert.deepEqual(sent(view, '/profile/versions')[0].body, { note: 'After the fair', seal: fixture('profile-draft').data.seal });
    view.close();
});

test('what the profile knows stands with how it is known, and a part with nothing in it says so', async () => {
    const view = await open('/strategy/knowledge?entity=7');
    const text = view.text();
    const part = (name) => view.all('button').find((one) => 'aria-pressed' in one.props && one.text().includes(name)).text().trim();

    assert.match(text, /Version 1, made on/);
    assert.match(text, /Activities\s*Retail/);
    assert.match(text, /Stated by the company/);
    assert.match(text, /What waits for you/);
    await view.click(part('Markets'));
    assert.match(view.text(), /Kuwait/);
    // A part is pressed in the drawing and is read under it; one with nothing in it says so there.
    await view.click(part('Exclusions'));
    assert.match(view.text(), /Nothing is said\. The company may have none\./);
    view.close();
});

test('whoever may only read sees all of it and nothing to press', async () => {
    const may = { profile: false, assets: false };
    const pages = {
        '/strategy/knowledge?entity=7': {}, '/strategy/knowledge?entity=7&state=proposed': { [`${at}/facts`]: fixture('facts') },
        '/strategy/brands?entity=7': { [`${at}/brands`]: fixture('brands') }, '/strategy/brands/1?entity=7': { [`${at}/brands/1`]: fixture('brands-one') },
        '/strategy/assets?entity=7': { [`${at}/assets`]: fixture('assets') }, '/strategy/assets?entity=7&asset=1': { [`${at}/assets/1`]: fixture('assets-one') },
        '/strategy/brands?entity=7&offer=4': { [`${at}/offers/4`]: fixture('offers-one') },
        '/strategy/onboarding?entity=7': { [`${at}/profile/questions`]: fixture('profile-questions'), [`${at}/facts`]: none },
    };

    for (const [path, answers] of Object.entries(pages)) {
        const view = await open(path, answers, { may });
        const said = view.all('button').map((one) => one.text().trim());
        for (const act of ['Add a statement', 'Add', 'Add a brand', 'Add a product or service', 'Add an address or a name', 'Add a role', 'Confirm', 'Refuse', 'Archive', 'Change', 'Read it now', 'Read the records', 'Nobody knows', 'It is so', 'Save the answer']) {
            assert.ok(!said.includes(act), `${path} offers "${act}"`);
        }
        assert.ok(!said.includes('Files'), path);
        view.close();
    }
});

test('the first open question is asked, what was found is one press, and nobody knows is an answer', async () => {
    const view = await open('/strategy/onboarding?entity=7', {
        [`${at}/profile/questions`]: fixture('profile-questions'), [`${at}/facts`]: ({ query }) => (query.get('state') === 'confirmed' ? none : fixture('facts')),
        [`POST ${at}/facts/decisions`]: { data: { done: [1], refused: [] } }, [`POST ${at}/facts`]: { data: { id: 99 } },
    });
    assert.match(view.text(), /8 of 26 questions are settled/);
    assert.match(view.text(), /Is it so\?/);
    await view.click(view.all('button').map((one) => one.props['aria-label']).find((label) => label?.startsWith('It is so:')));
    assert.equal(sent(view, '/facts/decisions')[0].body.decisions[0].is_so, true);

    await view.click('Nobody knows');
    const body = sent(view, `${at}/facts`)[0].body;
    assert.equal(body.is_unknown, true);
    assert.equal(body.section, 'identity');
    assert.equal(view.where().query.question, 'identity.country', 'and the next one is asked');
    view.close();
});

test('the records are read when somebody asks, and what could not be read is named', async () => {
    const view = await open('/strategy/onboarding?entity=7', {
        [`${at}/profile/questions`]: fixture('profile-questions'), [`${at}/facts`]: none,
        [`POST ${at}/profile/look`]: { data: { new: 3, known: 2, could_not: [{ key: 'x', text: 'The stock could not be read.', text_ar: 'تعذّرت قراءة المخزون.' }] } },
    });
    await view.click('Read the records');

    assert.match(view.text(), /New: 3\. Known already: 2\./);
    assert.match(view.text(), /The stock could not be read\./);
    view.close();
});

test('once everything is settled the way leads to the version', async () => {
    const all = change('profile-questions', (data) => ({ done: data.of, questions: data.questions.map((one) => ({ ...one, state: 'done', waiting: 0 })) }));
    const view = await open('/strategy/onboarding?entity=7', { [`${at}/profile/questions`]: all, [`${at}/profile/draft`]: fixture('profile-draft'), [`${at}/profile/versions`]: fixture('profile-versions') });

    assert.match(view.text(), /Every question has an answer/);
    await view.click('See the changes');
    assert.equal(view.where().path, '/strategy/knowledge');
    view.close();
});

test('a role of a brand is said with its country and its proof, and a role without one says so', async () => {
    const view = await open('/strategy/brands/1?entity=7', { [`${at}/brands/1`]: fixture('brands-one') });
    const text = view.text();

    // Each place is a field: the role that leads is the head of all of them, and another one is named in its own.
    assert.match(text, /What the company is to this brand\nAgent/);
    assert.match(text, /Kuwait\s*Proven[^\n]*[\s\S]*Proven by: .*Agency agreement for the Gulf/);
    assert.match(text, /United Arab Emirates\s*Not proven\s*Distributor/);
    // What waits names the role that no document proves.
    assert.match(text, /Not proven\s*Distributor, United Arab Emirates/);
    view.close();
});

test('a brand nobody spoke for is not given a role, whatever it sold', async () => {
    const view = await open('/strategy/brands/1?entity=7', { [`${at}/brands/1`]: change('brands-one', () => ({ role: null, rights: [], roles: [], state: 'proposed' })) });

    assert.match(view.text(), /Nobody has said yet what the company is to this brand\./);
    assert.match(view.text(), /Not said yet/);
    view.close();
});

test('what is asked for and what was paid stand apart, and no average is made up', async () => {
    const view = await open('/strategy/brands?entity=7&offer=4', { [`${at}/offers/4`]: fixture('offers-one') });
    const text = view.text();

    assert.match(text, /What we ask/);
    assert.match(text, /12\.500/);
    assert.match(text, /What we were paid on average/);
    assert.match(text, /Not linked to a product of the books\./);
    view.close();
});

test('an address is ours by the word of the company, and one of a reseller is never counted as ours', async () => {
    const view = await open('/strategy/assets?entity=7', { [`${at}/assets`]: fixture('assets') });
    const text = view.text();

    assert.match(text, /Ours by the company’s word/);
    assert.match(text, /Of a reseller/);
    assert.match(text, /No password and no right to post is ever needed\./);
    view.close();
});

test('the list of addresses takes what the bar over it says', async () => {
    const view = await open('/strategy/assets?entity=7&country=KW&state=all', { [`${at}/assets`]: none, '/strategy/companies/7/choices': fixture('choices') });
    const { query } = view.asked.find(({ path }) => path === `${at}/assets`);

    assert.equal(query.get('country'), 'KW');
    assert.equal(query.get('state'), 'all');
    assert.match(view.text(), /Nothing fits what is chosen\./);
    view.close();
});

test('addresses stand together by what is asked for, and what has none of it says so', async () => {
    const view = await open('/strategy/assets?entity=7&by=role', { [`${at}/assets`]: { ...fixture('assets'), data: [...fixture('assets').data].sort((one, other) => one.role.localeCompare(other.role)) } });
    const heads = view.all('h3').map((one) => one.text().trim());

    assert.equal(view.asked.find(({ path }) => path === `${at}/assets`).query.get('by'), 'role');
    assert.deepEqual(heads.filter((head) => /Official|reseller/i.test(head)).length, 2);
    view.close();
});

test('an address asks for no password, and is put away with a reason that its history keeps', async () => {
    const view = await open('/strategy/assets?entity=7&asset=1', { [`${at}/assets/1`]: fixture('assets-one'), [`POST ${at}/assets/decisions`]: { data: { done: [1], refused: [] } } });
    assert.match(view.text(), /What became of it/);
    assert.match(view.text(), /The company says it is its own\. Nothing else shows it yet\./);
    assert.ok(!view.all('input').some((field) => field.props.type === 'password'));
    await view.click('Archive');
    await view.fill('Reason', 'The shop was closed');
    await view.click('Archive');
    assert.deepEqual(sent(view, '/assets/decisions')[0].body, { what: 'archive', ids: [1], because: 'The shop was closed' });
    view.close();
});

test('what was found waits, and many are decided in one press', async () => {
    const found = { ...fixture('assets'), data: fixture('assets').data.map((one) => ({ ...one, state: one.id < 3 ? 'proposed' : 'confirmed' })) };
    const view = await open('/strategy/assets?entity=7', { [`${at}/assets`]: found, [`POST ${at}/assets/decisions`]: { data: { done: [1, 2], refused: [] } } });
    await view.fill('Choose all on this page', true);
    await view.click('Confirm');

    const { body } = sent(view, '/assets/decisions')[0];
    assert.equal(body.what, 'confirm');
    assert.deepEqual([...body.ids].sort(), [1, 2], 'and nothing that is decided already');
    view.close();
});

test('a paper that is not read yet is never shown as an empty one', async () => {
    const view = await open('/strategy/knowledge?entity=7&paper=1', { [`${at}/papers/1`]: change('papers-one', () => ({ has_been_read: false, text: null, numbers: [] })) });

    assert.match(view.text(), /The text of this paper is not read yet\./);
    assert.doesNotMatch(view.text(), /No text was found/);
    view.close();
});

test('a statement has its evidence, its history and a way to ask somebody', async () => {
    const view = await open('/strategy/knowledge?entity=7&fact=1', { [`${at}/facts/1`]: fixture('facts-one') });
    const text = view.text();

    assert.match(text, /What it rests on/);
    assert.match(text, /What was said here before|Since/);
    assert.match(text, /Ask for a check/);
    view.close();
});

test('rows of a table are seen before they are taken, and columns are named by a person', async () => {
    const view = await open('/strategy/knowledge?entity=7&import=1', { [`${at}/evidence-imports/1`]: fixture('evidence-imports-one'), [`PUT ${at}/evidence-imports/1/mapping`]: { data: {} } });
    assert.match(view.text(), /Differs from the record/);
    assert.match(view.text(), /A name is missing\./);
    await view.fill('Barcode', '');
    await view.fire(view.all('form')[0], 'submit');

    const { mapping } = sent(view, '/mapping')[0].body;
    assert.equal(mapping.name, 0);
    assert.ok(!('gtin' in mapping));
    view.close();
});

test('nothing yet, off, held in part and failed each say what they are', async () => {
    const empty = await open('/strategy/brands?entity=7', { [`${at}/brands`]: none });
    assert.match(empty.text(), /No brand was entered or found yet\./);
    empty.close();

    const off = await open('/strategy/brands?entity=7', { '/strategy/center/companies': strategyCompanies({ off: [7] }) });
    assert.ok(!off.asked.some(({ path }) => path.startsWith(`${at}/brands`)), 'nothing is asked of a company the center is off for');
    off.close();

    const failed = await open('/strategy/brands?entity=7', { [`${at}/brands`]: () => new Response('{"message":"down"}', { status: 500 }) });
    assert.match(failed.text(), /Try again|Retry/);
    assert.doesNotMatch(failed.text(), /No brand was entered/, 'a failure is not an empty list');
    failed.close();

    const gone = await open('/strategy/brands/9?entity=7', { [`${at}/brands/9`]: () => new Response('{"message":"gone"}', { status: 404 }) });
    assert.match(gone.text(), /This is not here/);
    gone.close();
});

test('in Arabic no code of ours and no loose figure stands in a sentence', async () => {
    for (const [path, answers] of Object.entries({
        '/strategy/knowledge?entity=7': {}, '/strategy/knowledge?entity=7&state=proposed': { [`${at}/facts`]: fixture('facts') }, '/strategy/brands/1?entity=7': { [`${at}/brands/1`]: fixture('brands-one') },
        '/strategy/brands?entity=7&offer=4': { [`${at}/offers/4`]: fixture('offers-one') }, '/strategy/assets?entity=7&asset=1': { [`${at}/assets/1`]: fixture('assets-one') },
        '/strategy/onboarding?entity=7': { [`${at}/profile/questions`]: fixture('profile-questions'), [`${at}/facts`]: none },
    })) {
        const view = await open(path, answers, { locale: 'ar' });
        assert.doesNotMatch(view.text(), /strategy\.\w|owner_stated|to_confirm|price_level|undefined|\bnull\b/, path);
        assert.deepEqual(view.driftingFigures(), [], path);
        view.close();
    }
});

test('names and words alone are confirmed and refused as well, and that no password is needed is said without a place', async () => {
    const words = { ...fixture('assets'), data: fixture('assets').data.filter(({ kind }) => kind === 'keyword').map((one) => ({ ...one, state: 'proposed' })) };
    const view = await open('/strategy/assets?entity=7&kind=keyword', { [`${at}/assets`]: words });
    const text = view.text();
    view.close();

    for (const one of ['Confirm', 'Refuse', 'No password and no right to post is ever needed.']) assert.ok(text.includes(one), `${one}: ${text}`);
});

test('that every place could be opened is said of all of them, and not of what a filter leaves', async () => {
    const said = async (path) => { const view = await open(path, { [`${at}/assets`]: fixture('assets') }); const text = view.text(); view.close(); return text; };

    assert.match(await said('/strategy/assets?entity=7'), /Every place that was read could be opened\./);
    assert.doesNotMatch(await said('/strategy/assets?entity=7&kind=website'), /Every place that was read could be opened/);
});

test('a part of the profile that is closed to the reader is named as closed, and is no part that stands empty', async () => {
    const held = change('profile', ({ sections, withheld }) => ({ withheld: [...withheld, 'offers'].filter((one, at, all) => all.indexOf(one) === at), sections: Object.fromEntries(Object.entries(sections).filter(([key]) => key !== 'offers')) }));
    const view = await open('/strategy/knowledge?entity=7', { [`${at}/profile`]: held });
    assert.match(view.text(), /: What is here is not open to you\./);
    view.close();
});

test('that no version was made is said only where they were asked for and came', async () => {
    const down = () => new Response('{"message":"down"}', { status: 500 });
    const view = await open('/strategy/knowledge?entity=7&tab=version', { [`${at}/profile/draft`]: fixture('profile-draft'), [`GET ${at}/profile/versions`]: down });
    assert.doesNotMatch(view.text(), /No version has been made yet/);
    view.close();
    const empty = await open('/strategy/knowledge?entity=7&tab=version', { [`${at}/profile/draft`]: fixture('profile-draft'), [`${at}/profile/versions`]: none });
    assert.match(empty.text(), /No version has been made yet/);
    empty.close();
});

test('that a document proves every role is said of all brands and not of some, and a role that was withdrawn is no role nobody spoke of', async () => {
    const all = fixture('brands');
    const proven = { ...all, data: all.data.map((one) => ({ ...one, state: 'confirmed', roles: [{ role: 'owner', country: null, is_proven: true }] })) };
    const said = async (path, answer) => { const view = await open(path, { [`${at}/brands`]: answer }, { may: {} }); const text = view.text(); view.close(); return text; };
    assert.match(await said('/strategy/brands?entity=7', proven), /A document proves every role\./);
    for (const [path, answer] of [['/strategy/brands?entity=7&q=a', proven], ['/strategy/brands?entity=7', { ...proven, meta: { ...all.meta, total: 90, last_page: 2, pages: 2 } }]]) {
        const text = await said(path, answer);
        assert.doesNotMatch(text, /A document proves every role/);
        assert.match(text, /None among those listed here\./);
    }
    const first = fixture('brands-one').data.rights[0];
    const open1 = async (rights) => { const view = await open('/strategy/brands/1?entity=7', { [`${at}/brands/1`]: change('brands-one', () => ({ rights })) }); const text = view.text(); view.close(); return text; };
    assert.doesNotMatch(await open1([{ ...first, withdrawn_at: '2027-01-02T08:00:00Z' }]), /Nobody has said yet what the company is/);
    const lapsed = [1, 2].map((id) => ({ ...first, id, proof: null, is_proven: false, has_lapsed: true, withdrawn_at: null }));
    assert.equal((await open1(lapsed)).match(/The document or registration that was named no longer holds/g).length, 2, 'each role whose paper ran out says what it wants');
});
