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
