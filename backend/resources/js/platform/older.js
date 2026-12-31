/*
 * What our pages ask of a browser that a browser we are built for does not know yet.
 *
 * The build writes our language down for the browsers of spring 2023 and later (Vite's `baseline-widely-available`: Safari 16.4, Chrome 111,
 * Firefox 114). What such a browser is to know by itself it leaves alone, and there a page that asks for it stays empty: an iPhone that ends
 * with iOS 16 puts no list into groups. `older.test.mjs` names what else is newer, and fails where a page asks for it.
 */
const give = (whom, name, value) => { if (!Object.hasOwn(whom, name)) Object.defineProperty(whom, name, { value, writable: true, configurable: true }); };

function into(items, keyOf, put) {
    let index = 0;
    for (const item of items) put(keyOf(item, index++), item);
}

give(Object, 'groupBy', (items, keyOf) => {
    const groups = Object.create(null);
    into(items, keyOf, (key, item) => (groups[key] ??= []).push(item));

    return groups;
});

give(Map, 'groupBy', (items, keyOf) => {
    const groups = new Map();
    into(items, keyOf, (key, item) => (groups.has(key) ? groups.get(key).push(item) : groups.set(key, [item])));

    return groups;
});

give(Array.prototype, 'toSorted', function (compare) { return [...this].sort(compare); });
give(Array.prototype, 'toReversed', function () { return [...this].reverse(); });
