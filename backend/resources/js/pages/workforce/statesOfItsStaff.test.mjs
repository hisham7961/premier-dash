/* What the pages of the employees, the people, the studio, the skills and the memory say in the states no walk meets: a list or a half that does not answer, work without a result and a result without work, two matters at once. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { employee } from '../../testing/workforceAcademy.mjs';
import { holderOf, workforceOffices } from '../../testing/workforce.mjs';
import { MEMORY_PAGES, memoryAnswers, item, shownItem } from '../../testing/workforceMemory.mjs';
import { PEOPLE_PAGES, mine, peopleAnswers } from '../../testing/workforcePeople.mjs';
import { advice, carriedOut } from '../../testing/workforceQuality.mjs';
import { skillLibrary } from '../../testing/workforceSkills.mjs';
import { REEM, STUDIO_PAGES, TEMPLATE, studioAnswers } from '../../testing/workforceStudio.mjs';

const O = '/workforce/offices/21';
const wrong = () => { throw new Error('this does not answer'); };
const words = (page) => page.text().replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ');
const at = (pages, answers, held = {}) => (path, over = {}) => openPage(path, { answers: { '/auth/me': holderOf(pages, held), '/workforce/center/offices': workforceOffices(), ...answers(), ...over } });
const people = at(PEOPLE_PAGES, () => ({ [`${O}/academy/employees/13`]: employee(), '/workforce/center/offices': { data: workforceOffices() }, ...peopleAnswers() }));
const studio = at([...STUDIO_PAGES, 'workforce.skills', 'workforce.skill'], studioAnswers);
const memory = at(MEMORY_PAGES, memoryAnswers);

test('where those who left cannot be read, the way back to those who are here stays', async () => {
    const page = await people('/workforce/people', { [`${O}/people`]: ({ query }) => (query.get('former') ? wrong() : peopleAnswers()[`${O}/people`]) });
    const past = () => page.all('button').find((one) => /left|before|former/i.test(one.text()));
    await page.fire(past(), 'click');
    assert.doesNotMatch(words(page), /Omar Saleh/);
    await page.fire(past(), 'click');
    const text = words(page);
    page.close();
    assert.match(text, /Omar Saleh/);
});

test('an employee that made something and has nothing in hand is said to have nothing in hand', async () => {
    const none = { data: [], meta: { total: 0, current_page: 1, per_page: 6, last_page: 1 } };
    const closed = { [`${O}/orders`]: none, [`${O}/performance/13`]: () => new Response('{}', { status: 403 }) };
    for (const over of [closed, { ...closed, [`${O}/results`]: wrong }]) {
        const page = await people('/workforce/employees/13', over);
        const text = words(page);
        page.close();
        assert.match(text, /nothing (is )?(in|open)|no (open )?(work|task)|nothing to do/i);
    }
});

test('the first thing that waits for the reader says that it is urgent, as every row does', async () => {
    const answer = mine();
    answer.data.groups[0].orders[0].priority = 'urgent';
    const page = await people('/workforce/my-work', { '/workforce/mine/orders': answer });
    const text = words(page);
    page.close();
    assert.match(text, /Urgent/);
});

test('who approves what weighs most is told although the way to work does not answer', async () => {
    const page = await studio('/workforce/studio', { [`${O}/studio`]: wrong });
    const said = page.all('h2').map((one) => one.text()).join(' ');
    page.close();
    assert.match(said, /approve/i);
});

test('while a part of a version is written, what it will do says that it could not be read', async () => {
    const page = await studio(`/workforce/studio/versions/${REEM}?step=duties`, { [`${O}/versions/${REEM}/preview`]: wrong });
    const again = page.all('button').filter((one) => /Try again/i.test(one.text())).length;
    page.close();
    assert.equal(again, 1);
});

test('a template whose terms do not answer is still opened and begun with from the list', async () => {
    const page = await studio('/workforce/studio/templates', { [`${O}/studio/templates/${TEMPLATE}`]: wrong });
    const to = page.all('a').map((one) => String(one.props.href));
    page.close();
    assert.ok(to.some((one) => one.endsWith(`/workforce/studio/templates/${TEMPLATE}`)), to.join(' '));
    assert.ok(to.some((one) => decodeURIComponent(one).includes(`from=template:${TEMPLATE}`)), to.join(' '));
});

test('a skill that breaks its contract is counted among those that wait to be read', async () => {
    const some = skillLibrary().data.skills.slice(0, 2).map((one, n) => ({ ...one, on: false, ready: false, why: n === 0 ? 'waits_for_review' : 'did_not_pass' }));
    const page = await at(['workforce.skills', 'workforce.skill', 'workforce.skillReviews'], () => ({}))('/workforce/skills/review', { '/workforce/center/skills/reviews': { data: { skills: some } }, ...Object.fromEntries(some.map((one) => [`/workforce/center/skills/${one.key}`, wrong])) });
    const lead = page.all('p').find((one) => String(one.props.class ?? '').includes('heap__lead'))?.text() ?? '';
    page.close();
    assert.match(lead, /^2/);
});

test('what was done about earlier advice stands although the advice of now does not answer', async () => {
    const page = await at(['workforce.performance', 'workforce.performance.advice'], () => ({}))('/workforce/performance/advice', { [`${O}/quality/advice`]: wrong, [`${O}/quality/advice/carried-out`]: carriedOut() });
    const text = words(page);
    page.close();
    assert.match(text, /Pause until the reason is mended/);
    assert.ok(advice().data.length > 0);
});

test('something remembered that waits for a yes and is out of date says both, and so does one a correction replaced', async () => {
    for (const [over, lines] of [[{ state: 'proposed' }, [/source says something else now/]], [{ state: 'replaced', replaced_by_id: 9 }, [/source says something else now/]], [{ state: 'proposed', replaced_by_id: 9 }, [/source says something else now/, /A correction/]]]) {
        const page = await memory('/workforce/memory/7', { [`${O}/knowledge/7`]: shownItem(over) });
        const text = words(page);
        page.close();
        for (const one of lines) assert.match(text, one);
    }
});

test('another version of something remembered says how it stands, when it was seen and that it is held', async () => {
    const later = item({ id: 9, state: 'proposed', text: 'It takes 60 days.', replaces_id: 7, observed_on: '2026-12-21', hold: { at: '2026-12-21T08:00:00+00:00', why: null } });
    const whole = shownItem();
    whole.data.history = [...whole.data.history, later];
    const page = await memory('/workforce/memory/7', { [`${O}/knowledge/7`]: whole });
    const lane = page.all('li').map((one) => one.text().replace(/[\u2060\u2066-\u2069]/g, '')).find((one) => /60 days/.test(one) && !/45/.test(one)) ?? '';
    page.close();
    assert.match(lane, /wait/i);
    assert.match(lane, /2026/);
    assert.match(lane, /hold/i);
});
