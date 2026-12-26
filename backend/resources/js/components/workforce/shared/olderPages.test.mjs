/*
 * The pages of the other centers beside the workforce: what they ask it for, what they say of it while it is off or
 * closed to their reader, and what they do while it does not answer.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { NOT_YET, openPage } from '../../../testing/openPage.mjs';
import { inbox, roundList, work } from '../../../testing/legalWork.mjs';
import { legalEntities } from '../../../testing/legal.mjs';

const { h } = await import('vue');
const { default: WhoWorksOn } = await import('./WhoWorksOn.vue');
const JS = new URL('../../../', import.meta.url);
const read = (file) => readFileSync(new URL(file, JS), 'utf8');

const layla = { id: 'd12', being: 'ai', name: 'Layla', name_ar: 'ليلى', title: 'Analyst', title_ar: 'محللة', to: '/workforce/employees/12' };
const hers = { id: 44, title: null, title_ar: null, stage: 'running', to: '/workforce/work/44', result: null };
/** What a server says that is off, that broke, and one that does not answer at all. */
const SILENT = [NOT_YET, () => new Response(JSON.stringify({ error: 'workforce_is_off', message: 'It is off' }), { status: 403 }), () => new Response('{}', { status: 500 })];
const ofTheWorkforce = (page) => page.asked.filter(({ path }) => path.startsWith('/workforce'));
const WORD = /workforce|AI employee|Layla/i;

/** A list of the law with the work behind its tasks, and beside it who works on a plan, as a page of the strategy names them. */
const older = (permissions, behind, who) => openPage('/legal/inbox', {
    permissions, beside: { render: () => h('aside', [h('p', 'The plan'), h(WhoWorksOn, { kind: 'plan', which: 3 })]) },
    answers: { '/legal/entities': legalEntities(), '/legal/inbox': inbox([work()]), '/legal/standing-tasks': roundList(), '/workforce/mine/work-behind': behind, '/workforce/mine/who-works-on': who },
});
const BEHIND = { data: [{ task: work().id, who: layla, office_id: 21, work: hers }] };
const WHO = { data: [{ ...layla, office: { id: 21, name: 'First Trading', name_ar: 'الأولى' }, work: hers }] };
const OWN = /Prepare the return[^]*The plan/;

test('where the center is off or closed to its reader an older page asks it for nothing and has no word of it', async () => {
    const page = await older(['legal.view'], BEHIND, WHO);
    assert.match(page.text(), OWN);
    assert.doesNotMatch(page.text(), WORD);
    assert.deepEqual(ofTheWorkforce(page), []);
    page.close();
});

test('where it is open an older page names who works on it, and stands whole while that is not known', async () => {
    const told = await older(['legal.view', 'workforce.view'], BEHIND, WHO);
    assert.equal(told.text().match(/Layla/g).length, 2);
    assert.equal(ofTheWorkforce(told).length, 2);
    told.close();

    for (const silent of SILENT) {
        const page = await older(['legal.view', 'workforce.view'], silent, silent);
        assert.equal(ofTheWorkforce(page).length, 2);
        assert.match(page.text(), OWN);
        assert.doesNotMatch(page.text(), WORD);
        page.close();
    }
});

test('no older page reaches the center by another way than these', () => {
    const files = readdirSync(JS, { recursive: true }).map(String).filter((file) => /\.(vue|js)$/.test(file));
    const known = new Set(files);
    const ofItsOwn = (file) => /^(?:pages|components|lib|i18n)\/workforce\/|^office\/|^components\/office\/|^testing\//.test(file);
    const next = (file) => [...read(file).matchAll(/(?:from|import\()\s*'(\.[^']+)'/g)].map(([, to]) => new URL(to, `file:///${file}`).pathname.slice(1)).filter((to) => known.has(to));
    const asks = (file) => next(file).some((to) => ['api/workforce.js', 'composables/useWorkforceView.js'].includes(to));
    // Everything that is loaded for a page outside the center, as far as the first file of the center itself.
    const seen = new Set();
    const follow = (file) => {
        if (seen.has(file)) return;
        seen.add(file);
        if (!ofItsOwn(file)) next(file).filter((to) => file !== 'router.js' || !to.startsWith('pages/workforce/')).forEach(follow);
    };
    follow('router.js');
    follow('app.js');
    assert.ok(seen.size > 700);

    assert.deepEqual([...seen].filter(asks).sort(), [
        'components/AnswerOffer.vue', // gives work that an answer of the assistant offers, once somebody presses it
        'components/workforce/shared/WhoWorksOn.vue',
        'components/workforce/shared/WorkBehind.vue',
    ]);
});
