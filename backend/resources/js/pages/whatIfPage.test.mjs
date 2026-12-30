/*
 * The finance simulator: what it refuses is said in words, and the way to the one that reads the law.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';

const lever = (key, en, ar) => ({ lever: key, modelled: true, en, ar, reason: null, reason_ar: null });
const levers = {
    data: [lever('sales_volume', 'Sales volume', 'حجم المبيعات'), lever('selling_price', 'Selling price', 'سعر البيع')],
    meta: { limit_percent: 500, requires_volume: ['selling_price'], requires_volume_because: 'Say how the volume moves.', requires_volume_because_ar: 'اذكر كيف يتغيّر الحجم.' },
};

/** The enterprise center is off, so its questions are not offered. */
const answers = (over = {}) => ({ '/analytics/what-if/levers': levers, '/enterprise/center': { data: { on: false, companies: [], areas: [] } }, ...over });

test('a refusal is what the server said, and the limit counted is the number of levers', async () => {
    const refused = () => new Response(JSON.stringify({ message: 'The given data was invalid.', errors: { assumptions: ['A simulation needs at least one assumption.'] } }), { status: 422 });
    const page = await openPage('/what-if', { answers: answers({ 'POST /analytics/what-if': refused }) });

    try {
        assert.match(page.text(), /Up to 2 assumptions at once\./);
        await page.click('Sales volume');
        await page.click('Run the scenario');
        assert.match(page.text(), /A simulation needs at least one assumption\./);
    } finally {
        page.close();
    }
});

test('one press on a step asks at once, and the number stays to be changed', async () => {
    let asked = null;
    const keep = (request) => { asked = request; return new Response(JSON.stringify({ message: 'No.', errors: { assumptions: ['Not today.'] } }), { status: 422 }); };
    const page = await openPage('/what-if', { answers: answers({ 'POST /analytics/what-if': keep }) });

    try {
        await page.click('Sales volume, +5%');
        assert.ok(asked, 'the step asks at once');
        assert.match(page.text(), /Not today\./);
        assert.match(page.text(), /Run the scenario/, 'the number can be changed beside the answer');
    } finally {
        page.close();
    }
});

test('it opens the simulator that reads the law, to whoever may read that one', async () => {
    const page = await openPage('/what-if', { locale: 'ar', answers: answers({ '/legal/simulations': { data: [], meta: {} }, '/legal/simulation-types': { data: {}, meta: {} } }) });
    try {
        assert.match(page.text(), /لمعرفة ما تطلبه قواعد الضرائب والشركات من القرار أيضاً: ?المحاكاة/);
        await page.click('المحاكاة');
        assert.equal(page.where().name, 'legal.simulator');
    } finally {
        page.close();
    }

    const closed = await openPage('/what-if', { answers: answers(), permissions: ['finance.view', 'finance.view_simulations'] });
    try {
        assert.doesNotMatch(closed.text(), /tax and company rules/);
    } finally {
        closed.close();
    }
});
