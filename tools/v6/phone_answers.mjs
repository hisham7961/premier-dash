/*
 * Writes the invented answers the pages of the web are tested with for the tests of the phone, so that both
 * read the same shapes: `resources/js/testing/workforce<Piece>.mjs` becomes
 * `tools/screens/fixtures/workforce-<piece>.json`, an answer for each address of the office 21.
 *
 *     node tools/v6/phone_answers.mjs cost quality gov
 *
 * `houses` are the invented houses the engine of the web is looked at with, for the pictures and the measures of the phone.
 */
import { writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

/** What the web reads from its page while it starts. */
globalThis.window ??= {};

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const office = '/workforce/offices/21';
/** Where the tests of the web name each answer beside its page, the addresses stand here. */
const ADDRESSES = {
    office: (its) => ({
        [`${office}/now`]: its.now(), [`${office}/events`]: its.after(), '/workforce/mine/houses': its.houses(),
        ...Object.fromEntries(['d1', 'd2', 'd3', 'd4', 'u7'].map((id) => [`${office}/figures/${id}`, its.panel(id)])),
    }),
    work: (its) => ({
        [`${office}/tasks/board`]: its.board(), [`${office}/tasks`]: its.tasks(), [`${office}/orders`]: { data: [its.lineOf(5, 'تكلفة التوصيل', { steps_done: 2, steps_known: 6 })], meta: { total: 1, page: 1, pages: 1 } },
        [`${office}/orders/4`]: its.orderIn('running', { run: { id: 31, state: 'running', steps_done: 1, steps_known: 3, heard_at: '2026-12-22T08:59:00Z' } }), [`${office}/orders/4/runs`]: its.runs(), [`${office}/orders/4/runs/31`]: { data: its.run() },
        [`${office}/results`]: its.results(), [`${office}/results/9`]: its.result(), [`${office}/whom`]: its.whom(), [`${office}/methods`]: its.methods(), [`${office}/choices`]: { data: { department: [{ value: 3, name: 'Purchasing', name_ar: 'المشتريات' }] } },
    }),
    chief: (its) => ({
        [`${office}/playbooks`]: its.playbooks(), [`${office}/ask`]: { data: its.plan() }, [`${office}/ask?question`]: { data: its.asks() },
        [`${office}/projects`]: its.projects([its.projectLine(4, 'proposed', { due_on: '2027-01-20', priority: 'high' }), its.projectLine(5, 'running', { steps: { all: 3, done: 1, without: 1 }, comes_first: { because: [{ key: 'due', text: 'It is due soon', text_ar: 'موعده قريب' }] } })], { counts: { proposed: 1, running: 1, completed: 2 } }),
        [`${office}/projects/4`]: its.project('proposed', { proposed: its.versionOf(1, 'proposed'), may: ['accept', 'refuse', 'change', 'cancel'] }), [`${office}/projects/4/plans/1`]: { data: its.versionOf(1, 'proposed') },
        [`${office}/projects/5`]: its.project('running', { id: 5, title: 'Project 5', steps: { all: 3, done: 1, without: 1 }, plan: its.versionOf(1, 'accepted', { steps: its.steps({ market: its.became('completed', { ended_at: '2026-12-22T09:00:00Z', result: { id: 9, to: '/workforce/results/9' } }), demand: its.became(null, { left_out: { key: 'nobody_has_this_role', text: 'Nobody in this office has this role.', text_ar: 'لا أحد في هذا المكتب يشغل هذا الدور.' }, to: null }), fit: its.became('running', { began_at: '2026-12-22T09:00:00Z', attempts: 2 }) }) }), may: ['change', 'without', 'cancel'] }),
        [`${office}/whom`]: { data: [{ ...its.SAMI, held: null, may_review: false }, { ...its.HUDA, held: null, may_review: true }], meta: { may: ['give'] } }, [`${office}/methods`]: { data: [{ key: 'market_picture', name: 'Market picture', name_ar: 'صورة السوق', fields: [], is_ready: true, why: null }] },
    }),
    quality: (its) => ({
        [`${office}/quality`]: its.quality(), [`${office}/quality/reviews`]: its.reviews(), [`${office}/quality/reviews/41`]: its.review(), [`${office}/quality/reviews/42`]: its.contradiction(),
        [`${office}/quality/rules`]: its.rules(), [`${office}/orders/4/quality`]: its.workQuality(), [`${office}/performance`]: its.performance(), [`${office}/performance/12`]: its.oneOf(),
        [`${office}/quality/advice`]: its.advice(), '/workforce/center/advice/sharing': its.sharing(), [`${office}/quality/models`]: its.models(),
    }),
    academy: (its) => ({
        [`${office}/academy`]: its.overview(), [`${office}/academy/employees/12`]: its.employee(), [`${office}/academy/employees/14`]: its.neverTested(),
        [`${office}/academy/trials`]: its.trials(), [`${office}/academy/trials/5`]: its.trial(), [`${office}/academy/trials/6`]: its.trial('running', { id: 6 }),
        [`${office}/academy/materials`]: its.materials(), [`${office}/academy/materials/33`]: its.material(), [`${office}/academy/materials/31`]: its.material('read', { id: 31 }), [`${office}/academy/materials/30`]: its.material('approved', { id: 30, until: '2027-06-30', knowledge_id: 88 }),
        [`${office}/academy/exercises`]: its.exercises(), [`${office}/academy/curricula`]: its.curricula(), [`${office}/academy/practice`]: its.practice(), [`${office}/academy/choices`]: its.choices(),
        [`${office}/academy/feedback`]: its.feedback(), [`${office}/academy/lessons`]: its.lessons(), [`${office}/academy/lessons/61`]: its.lesson(), [`${office}/academy/lessons/60`]: its.lesson('draft', { id: 60, observed: null, observed_on: null, difference: null }),
        [`${office}/departments`]: its.departments(), [`${office}/skills`]: its.skills(),
    }),
};
/** An answer that is worked out of the question is given for the question without any narrowing. */
const said = (answer, path) => (typeof answer === 'function' ? answer({ path, query: new URLSearchParams() }) : answer);

for (const piece of process.argv.slice(2)) {
    if (piece === 'houses') {
        const { LAYOUTS } = await import(join(root, 'backend/resources/js/office/samples.js'));
        writeFileSync(join(root, 'tools/screens/fixtures/workforce-houses.json'), `${JSON.stringify({ company: LAYOUTS.company(), group: LAYOUTS.group() })}\n`);
        continue;
    }
    const name = piece[0].toUpperCase() + piece.slice(1);
    const from = await import(join(root, 'backend/resources/js/testing', `workforce${name}.mjs`));
    const answers = Object.entries((from[`${piece}Answers`] ?? (() => ADDRESSES[piece](from)))()).filter(([path, answer]) => answer !== undefined && path !== '/workforce/center/offices').map(([path, answer]) => [path, said(answer, path)]);
    writeFileSync(join(root, 'tools/screens/fixtures', `workforce-${piece}.json`), `${JSON.stringify(Object.fromEntries(answers), null, 1)}\n`);
    console.log(`${piece}: ${answers.length}`);
}
