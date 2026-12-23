/*
 * An answer about the legal entity a reader has left never lands under the name of the one they
 * are reading now, however late it comes.
 *
 * `useResource.test.mjs` proves the two halves of the guard on their own. This opens a page and
 * changes the entity while its answer is still on the way, because the figures of one company under
 * another's heading is what the guard is there to prevent.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { legalEntities, money } from '../testing/legal.mjs';

/** An answer the test keeps in its hand until it chooses to give it. */
function held() {
    let give;
    const answer = new Promise((resolve) => { give = resolve; });

    return { answer: () => answer, give };
}

async function until(happened, what) {
    for (let tries = 0; ! happened(); tries += 1) {
        assert.ok(tries < 1000, `${what} never happened`);
        await new Promise((resolve) => setTimeout(resolve, 5));
    }
}

const position = (net) => ({
    data: {
        figures: Object.fromEntries(['tax_net', 'tax_collected', 'tax_paid', 'taxable_base', 'sales_base', 'tax_estimated',
            'estimate_difference', 'base_at_a_decided_rate', 'base_without_a_decided_rate'].map((key) => [key, money(net)])),
        basis: {
            companies_counted: 1, companies_excluded_unverified: 0, sale_shapes: 0, sale_shapes_decided: 0,
            sale_shapes_decided_without_a_value: 0, sale_shapes_undecided: 0, rates_in_force: [], rate_changed_on: [], rules_ambiguous: [], sale_attributes_read: [],
        },
        classification: { state: 'ok', shapes: [] },
    },
    meta: { recorded_note: '', base_note: '', estimate_note: '' },
});

test('the late answer of the entity just left is dropped', async () => {
    const late = held();
    const page = await openPage('/legal/tax-position?entity=2', {
        answers: {
            '/legal/entities': legalEntities({ name: 'Harbour Trading' }, { name: 'Saltmarsh Trading' }),
            '/legal/entities/1/tax-position': late.answer,
            '/legal/entities/2/tax-position': position('222.222'),
            '/reports': { data: [], meta: {} },
        },
    });
    const asked = (entity) => page.asked.filter((request) => request.path === `/legal/entities/${entity}/tax-position`).length;
    const shown = (figure) => page.text().includes(figure);

    /** Chooses an entity and does not wait for what it brings, as a reader does not. */
    const choose = (entity) => {
        const chooser = page.all('select').find((field) => field.text().includes('Saltmarsh Trading'));
        chooser.options.forEach((option) => { option.selected = String(option._value ?? option.props.value) === String(entity); });
        Object.assign(chooser, { value: entity, _value: entity });

        return page.fire(chooser, 'change');
    };

    try {
        assert.ok(shown('222.222'));

        const left = choose(1);
        await until(() => asked(1) === 1, 'the question about the first entity');
        await until(() => ! shown('222.222'), 'taking the figures of the second entity down');

        // The reader goes back, and only then does the first answer come.
        const back = choose(2);
        await until(() => asked(2) === 2, 'the question about the second entity');
        late.give(position('111.111'));
        await Promise.all([left, back]);

        assert.ok(shown('222.222'));
        assert.ok(! shown('111.111'), 'the figures of the entity just left stand under the name of the other');
    } finally {
        late.give(position('111.111'));
    }
    page.close();
});
