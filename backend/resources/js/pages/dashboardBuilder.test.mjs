/* Somebody's own dashboard while they arrange it: by hand or by key, seen as it will be, and not lost by leaving. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../testing/openPage.mjs';

const read = (name) => JSON.parse(readFileSync(new URL(`../../../../tools/screens/fixtures/${name}.json`, import.meta.url)));
const [list, one, render, catalogue, metrics] = ['dashboards', 'dashboard-show', 'dashboard-render', 'dashboard-catalogue', 'analytics-metrics'].map(read);

const open = (answers = {}) => openPage('/dashboards', {
    companies: [{ id: 1, name: 'First Trading' }],
    answers: { '/dashboards': list, '/dashboards/1': one, '/dashboards/2': one, '/dashboards/1/render': render, '/dashboards/2/render': render, '/dashboards/catalogue': catalogue, '/insights': { data: [] }, '/analytics/metrics': metrics, '/targets': { data: [] }, '/dashboard': { data: null }, 'POST /analytics/query': { data: { rows: [], totals: {} }, meta: { definitions: [] } }, ...answers },
});
const grips = (page) => page.all('button').filter((piece) => /arrow keys/.test(piece.text()));
const board = (page, name) => page.all('button').find((piece) => piece.props.class?.includes('board') && piece.text().includes(name));

test('a part is moved with the arrow keys, and where it stands now is told', async () => {
    const page = await open();
    await page.click('Arrange');
    assert.equal(grips(page).length, one.data.widgets.length);
    await page.fire(grips(page)[0], 'keydown', { key: 'ArrowRight' });
    assert.match(page.text(), /place 2 of 7/);
    await page.fire(grips(page)[0], 'keydown', { key: 'a' });
    assert.match(page.text(), /place 2 of 7/, 'any other key moves nothing');
    page.close();
});

test('what is arranged and not saved is not left without being asked', async () => {
    const page = await open();
    await page.click('Arrange');
    await page.go('/targets');
    assert.equal(page.where().path, '/targets', 'nothing was changed, so nothing is asked');
    assert.doesNotMatch(page.text(), /Leave without saving/);
    page.close();

    const again = await open();
    await again.click('Arrange');
    await again.fire(grips(again)[0], 'keydown', { key: 'ArrowRight' });
    let going = again.go('/targets');
    await again.settle();
    assert.match(again.text(), /Leave without saving\?[^]*is not saved and will be lost\./);
    await again.click('Keep writing');
    await going;
    assert.equal(again.where().path, '/dashboards');
    going = again.go('/targets');
    await again.settle();
    await again.click('Leave without saving');
    await going;
    assert.equal(again.where().path, '/targets');
    again.close();
});

test('a part that is added asks its question at once, and is stored only when saved', async () => {
    const page = await open();
    await page.click('Arrange');
    const kind = page.all('button').find((piece) => piece.props.class === 'kind' && /KPI|figure/i.test(piece.text()) && !piece.props.disabled);
    await page.fire(kind, 'click');
    assert.equal(grips(page).length, one.data.widgets.length + 1);
    await new Promise((resolve) => { setTimeout(resolve, 420); });
    await page.settle();
    assert.ok(page.asked.some(({ path }) => path === '/analytics/query'), 'it is seen as it will be');
    assert.equal(page.asked.filter(({ method, path }) => method === 'PATCH' && path === '/dashboards/1').length, 0);
    page.close();
});

test('another dashboard is one press away', async () => {
    const page = await open();
    await page.fire(board(page, 'sales view'), 'click');
    assert.ok(page.asked.some(({ path }) => path === '/dashboards/2'));
    page.close();
});
