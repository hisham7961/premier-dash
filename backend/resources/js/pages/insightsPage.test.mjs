/* The findings, opened by a link that names its days: when the page opens, and when it stands there already. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../testing/openPage.mjs';

const fixture = JSON.parse(readFileSync(new URL('../../../../tools/screens/fixtures/insights-en.json', import.meta.url)));
const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const open = (path) => openPage(path, { companies, answers: { '/insights': fixture } });
const asked = (page) => page.asked.filter(({ path }) => path === '/insights').map(({ query }) => ['range', 'start', 'end', 'companies[]'].map((name) => query.get(name)));

test('a range in the address opens the findings with those days', async () => {
    const page = await open('/insights?range=custom&start=2026-05-01&end=2026-05-31&companies=2');
    assert.deepEqual(asked(page), [['custom', '2026-05-01', '2026-05-31', '2']]);
});

test('a range in the address moves the findings that stand there already', async () => {
    const page = await open('/insights');
    await page.go('/insights?range=last_90_days');
    assert.equal(asked(page).at(-1)[0], 'last_90_days');
    await page.go('/insights?range=custom&start=2026-05-01&end=2026-05-31');
    assert.deepEqual(asked(page).at(-1).slice(0, 3), ['custom', '2026-05-01', '2026-05-31']);
    const before = asked(page).length;
    await page.go('/insights?range=no_such_range');
    assert.equal(asked(page).length, before, 'what is no range changes nothing');
});

test('the finding named in the address is the one that is read', async () => {
    const page = await open('/insights?open=margin_compression');
    assert.match(page.text(), /Gross margin fell 3\.6 points[^]*40\.8%/);
    assert.equal(asked(page).length, 1, 'which one is read is not asked of the server');
    page.close();
});

test('to come back to a finding a day is asked for first, and filed with it', async () => {
    const page = await openPage('/insights?open=margin_compression', { companies, answers: { '/insights': fixture, 'POST /insights/decisions': { data: {} } } });
    await page.click('Follow up');
    const filed = () => page.asked.filter(({ method, path }) => method === 'POST' && path === '/insights/decisions');
    assert.equal(filed().length, 0, 'the press opens the day and files nothing');
    const day = page.all('input').find((piece) => piece.props.type === 'date');
    await page.fire(day, 'input', { target: { value: '2027-01-10' } });
    await page.fire(page.all('form').find((piece) => piece.props.class?.includes('finding__day')), 'submit');
    assert.deepEqual([filed().length, filed()[0]?.body.state, filed()[0]?.body.follow_up_on], [1, 'follow_up', '2027-01-10']);
    page.close();
});
