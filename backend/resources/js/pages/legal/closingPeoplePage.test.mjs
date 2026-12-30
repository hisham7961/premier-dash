/* Who prepares, reviews and approves the books: the company that is short of approvers is drawn first, and each person once. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { visit } from '../../testing/visit.mjs';

const enough = { id: 1, name: 'First Trading', approvers: 2, holders: {
    prepare: [{ id: 5, name: 'Example accountant', how: 'role' }],
    review: [{ id: 6, name: 'Example reviewer', how: 'delegated' }],
    approve: [{ id: 7, name: 'Example owner', how: 'owner' }, { id: 6, name: 'Example reviewer', how: 'role' }],
} };
const short = { id: 2, name: 'Second Trading', approvers: 1, holders: { prepare: [], review: [], approve: [{ id: 7, name: 'Example owner', how: 'owner' }] } };
const answer = (companies, more = {}) => ({ data: { companies, delegations: [], may_give: [], ...more }, meta: { parts: [], approvers_of_a_sensitive_decision: 2 } });
const open = (body, look) => visit('/legal/closing/people', { '/legal/closing/authority': body }, {}, look);
const rows = (page) => page.all('th').filter((piece) => piece.props.scope === 'row').map((piece) => piece.text().trim());
const press = (page, name) => page.fire(page.all('button').find((piece) => 'aria-pressed' in piece.props && piece.text().includes(name)), 'click');

test('the company with too few to approve is drawn before the others, and says what it lacks', async () => {
    await open(answer([enough, short]), async (page) => {
        assert.match(page.text(), /1 company has too few/);
        assert.match(page.text(), /Only 1 person can approve here, and a year takes two\./);
        assert.deepEqual(rows(page), ['Example owner']);
    });
});

test('a person with two parts stands once, and whoever can approve stands first', async () => {
    await open(answer([enough, short]), async (page) => {
        await press(page, 'First Trading');
        assert.deepEqual(rows(page), ['Example reviewer', 'Example owner', 'Example accountant']);
        assert.match(page.text(), /Given for this company/);
        assert.doesNotMatch(page.text(), /Only 1 person can approve here/);
    });
});

test('one company is no choice, and nobody is offered to give what they may not', async () => {
    await open(answer([enough]), async (page) => {
        assert.match(page.text(), /2 people/);
        assert.equal(page.all('button').some((piece) => piece.text().trim() === 'Give it'), false);
        assert.match(page.text(), /Nothing has been given for a time\./);
    });
});
