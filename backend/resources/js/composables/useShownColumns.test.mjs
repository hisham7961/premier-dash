/*
 * Which columns of a list are in view: the one that names the row and the one it is ordered by stay, the choice is kept for each list, and a
 * column that is new is seen.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { ref } from 'vue';

const kept = new Map();
globalThis.localStorage = { getItem: (key) => kept.get(key) ?? null, setItem: (key, value) => kept.set(key, value) };
const { useShownColumns } = await import('./useShownColumns.js');

const columns = ref([{ key: 'name', label: 'Name' }, { key: 'city', label: 'City' }, { key: 'orders', label: 'Orders' }, { key: 'owed', label: 'Owed' }]);
const keys = (choice) => choice.shown.value.map(({ key }) => key);

test('a column is put away and brought back, and how many are away is counted', () => {
    const choice = useShownColumns('one', columns);
    choice.turn('city');
    choice.turn('owed');
    assert.deepEqual([keys(choice), choice.hidden.value], [['name', 'orders'], 2]);
    choice.turn('city');
    assert.deepEqual([keys(choice), choice.hidden.value], [['name', 'city', 'orders'], 1]);
    choice.all();
    assert.deepEqual([keys(choice), choice.hidden.value], [['name', 'city', 'orders', 'owed'], 0]);
});

test('what names the row stays, and so does what the rows are in the order of', () => {
    const sort = ref('owed');
    const choice = useShownColumns('two', columns, () => sort.value);
    choice.turn('name');
    choice.turn('owed');
    assert.deepEqual(keys(choice), ['name', 'city', 'orders', 'owed']);
    assert.deepEqual(choice.choices.value.filter(({ stays }) => stays).map(({ key }) => key), ['name', 'owed']);
    sort.value = 'orders';
    assert.deepEqual(keys(choice), ['name', 'city', 'orders']);
});

test('the choice is kept for its own list, a new column is seen, and what cannot be read is no choice', () => {
    useShownColumns('three', columns).turn('city');
    const more = ref([...columns.value, { key: 'last', label: 'Last order' }]);
    assert.deepEqual(keys(useShownColumns('three', more)), ['name', 'orders', 'owed', 'last']);
    assert.deepEqual(keys(useShownColumns('four', more)), ['name', 'city', 'orders', 'owed', 'last']);
    kept.set('premier.columns.five', '{"a":');
    assert.deepEqual(keys(useShownColumns('five', columns)), ['name', 'city', 'orders', 'owed']);
});

test('a place that shows one list after another keeps a choice for each', () => {
    const list = ref('left');
    const choice = useShownColumns(() => list.value, columns);
    choice.turn('city');
    list.value = 'right';
    assert.deepEqual(keys(choice), ['name', 'city', 'orders', 'owed']);
    choice.turn('owed');
    list.value = 'left';
    assert.deepEqual(keys(choice), ['name', 'orders', 'owed']);
});
