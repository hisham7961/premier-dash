/*
 * The register of decisions, opened from an entry of the calendar.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';

const act = (id, title) => ({
    id, kind: 'capital_increase', record_state: 'recorded', masked: false, title, title_ar: null,
    decided_on: '2026-05-04', decided_on_is_unknown: false, decided_by_body: null, operative_from: null, operative_to: null,
    registrations: [], default_requirement: null,
});

test('the decision a link names is marked among the others', async () => {
    const page = await openPage('/legal/governance?entity=1&act=2', {
        permissions: ['legal.view'],
        answers: {
            '/legal/entities': legalEntities(), '/legal/governance-act-kinds': { data: [] },
            '/legal/entities/1/governance-acts': { data: [act(1, 'An earlier decision'), act(2, 'The one it is about')], meta: {} },
            '/legal/entities/1/governance-standing': { data: { existence: null, lifecycle: {} } },
        },
    });
    try {
        const marked = page.all('li').filter((row) => /act--named/.test(row.props.class ?? '')).map((row) => [row.props.id, /The one it is about/.test(row.text())]);
        assert.deepEqual(marked, [['act:2', true]]);
    } finally {
        page.close();
    }
});
