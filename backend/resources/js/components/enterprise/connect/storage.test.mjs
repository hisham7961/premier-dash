/* The storages a provider puts the reports of an account in, beside a page of a company. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { h } from 'vue';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';

const host = 'invented-reports.cloud.example';
const storage = (over = {}) => ({ id: 4, host, state: 'asked', says: 'Waits for a yes', says_ar: 'ينتظر الموافقة', seen_at: '2026-12-22T08:00:00Z', decided_at: null, decided_by: null, ...over });
const life = (storages, may = ['decide_storage']) => ({ storages, may });
const at = '/enterprise/companies/7/builder';
const put = '/enterprise/companies/7/accounts/12/storages/4';

async function open(its, answers = {}, rest = {}) {
    const { default: Part } = await import('./StorageOfAnAccount.vue');
    let told = 0;
    const page = await openPage('/enterprise/connectors/written?entity=7', {
        answers: { '/enterprise/center': enterpriseCenter(), [`${at}/versions`]: { data: [], meta: { may_write: false, sees_writing: false } }, ...answers }, beside: { render: () => h(Part, { account: 12, life: its, onDecided: () => { told += 1; } }) }, ...rest,
    });

    return { page, read: () => plain(page.text()), told: () => told };
}

test('the whole name is shown before it is confirmed, and the very name that was seen is sent', async () => {
    const sent = [];
    const { page, read, told } = await open(life([storage()]), { [`PUT ${put}`]: ({ body }) => { sent.push(body); return { data: {} }; } });

    assert.match(read(), /A reading waits for you/);
    assert.ok(read().includes(`The provider put a report at ${host}. Nothing is read from there`));
    await page.click('Confirm this name');
    assert.ok(read().includes(`will be read from ${host}, and from no other name`));
    assert.deepEqual(sent, []);
    await page.click('Confirm this name');
    await page.until(() => told() === 1);
    assert.deepEqual(sent, [{ approve: true, host }]);
    assert.equal(told(), 1);
    await page.close();
});

test('one that is confirmed can be taken back, and whoever may only look is offered nothing', async () => {
    const own = [storage({ state: 'approved', says: 'Approved', says_ar: 'ووفق عليه', decided_by: 'Noor', decided_at: '2026-12-22T08:30:00Z' })];
    const { page, read } = await open(life(own));
    assert.doesNotMatch(read(), /waits for you|Refuse/);
    assert.match(read(), /Noor/);
    assert.match(read(), /Take back/);
    await page.close();

    const looks = await open(life([storage()], []));
    assert.match(looks.read(), /invented-reports/);
    assert.doesNotMatch(looks.read(), /Confirm this name|Refuse/);
    await looks.page.close();
});

test('nothing stands there where the provider names no storage, and Arabic says all of it', async () => {
    const none = await open(life([]));
    assert.doesNotMatch(none.read(), /puts its reports/);
    await none.page.close();

    const arabic = await open(life([storage()]), {}, { locale: 'ar' });
    assert.match(arabic.read(), /قراءة تنتظر قرارك/);
    assert.match(arabic.read(), /ينتظر الموافقة/);
    assert.doesNotMatch(arabic.read(), /enterprise\.reports|Waits for a yes/);
    await arabic.page.close();
});

test('the storage a reading waits for says beside what leads when it was met', async () => {
    const { default: Part } = await import('./StorageOfAnAccount.vue');
    const { show } = await import('../../../testing/drawings.mjs');
    const page = await show(Part, { account: 12, life: life([storage()]), only: 'waiting' });
    assert.match(plain(page.text()), /Dec 22, 2026/);
});
