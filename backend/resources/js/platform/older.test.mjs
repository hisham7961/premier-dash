/* A browser we are built for, and that is some years old, opens every page: nothing is asked of it that it does not know. */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';

const GIVEN = [[Object, 'groupBy'], [Map, 'groupBy'], [Array.prototype, 'toSorted'], [Array.prototype, 'toReversed']];
const BILLS = [{ of: 'b', n: 2 }, { of: 'a', n: 1 }, { of: 'b', n: 3 }, { of: undefined, n: 4 }, { of: 7, n: 5 }];

/** What each of them answers here, as it can be held against another answer. */
const answers = () => ({
    object: Object.entries(Object.groupBy(BILLS, ({ of }) => of)),
    objectOf: Object.getPrototypeOf(Object.groupBy([], () => 'a')),
    byPlace: Object.entries(Object.groupBy(new Set(['x', 'y', 'z']), (_, index) => index % 2)),
    map: [...Map.groupBy(BILLS, ({ of }) => of)],
    mapByPlace: [...Map.groupBy('abc', (_, index) => index > 0)],
    sorted: BILLS.toSorted((one, other) => other.n - one.n),
    sortedByName: ['b', 'a', undefined, 'c'].toSorted(),
    reversed: BILLS.toReversed(),
    left: BILLS.map(({ n }) => n),
});

test('what an older browser lacks answers as it does in a new one', async () => {
    const native = GIVEN.map(([whom, name]) => [whom, name, Object.getOwnPropertyDescriptor(whom, name)]);
    const expected = answers();
    try {
        for (const [whom, name] of GIVEN) delete whom[name];
        assert.throws(answers, TypeError);
        await import('./older.js?without');
        for (const [whom, name, { value }] of native) {
            assert.notEqual(whom[name], value, name);
            assert.equal(Object.getOwnPropertyDescriptor(whom, name).enumerable, false, name);
        }
        assert.deepEqual(answers(), expected);
    } finally {
        for (const [whom, name, own] of native) Object.defineProperty(whom, name, own);
    }
});

test('what a browser knows by itself is left as it is', async () => {
    const native = GIVEN.map(([whom, name]) => whom[name]);
    await import('./older.js?with');
    assert.deepEqual(GIVEN.map(([whom, name]) => whom[name]), native);
});

test('it is there before anything else of the program, and before the pages of a stranger', () => {
    const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');
    const first = (path) => /^import [^;]*'([^']+)';/m.exec(read(path))[1];

    assert.equal(first('../boot.js'), './platform/older.js');
    for (const [entrance, boot] of [['../app.js', './boot.js'], ['../first.js', './boot.js'], ['../outside/index.js', '../boot.js']]) assert.equal(first(entrance), boot, entrance);
});

/** Newer than Safari 16.4, Chrome 111 or Firefox 114, and not given by `older.js`. */
const NEWER = {
    'Promise.withResolvers': /\bPromise\.withResolvers\b/,
    'Promise.try': /\bPromise\.try\b/,
    'Array.fromAsync': /\bArray\.fromAsync\b/,
    'toSpliced and with of a list': /\.toSpliced\(|\]\.with\(/,
    'what sets are to each other': /\.(?:union|intersection|difference|symmetricDifference|isSubsetOf|isSupersetOf|isDisjointFrom)\(/,
    'the steps of an iterator': /\.(?:keys|values|entries)\(\)\s*\.(?:map|filter|take|drop|flatMap|reduce|toArray|forEach|some|every|find)\(|\bIterator\./,
    'URL.canParse and URL.parse': /\bURL\.(?:canParse|parse)\b/,
    'AbortSignal.any': /\bAbortSignal\.any\b/,
    'checkVisibility': /\.checkVisibility\(/,
    'the pop-over of the browser': /\.(?:showPopover|hidePopover|togglePopover)\(|\spopover(?:target)?[\s=>]/,
    'Intl.DurationFormat and Intl.Segmenter': /\bIntl\.(?:DurationFormat|Segmenter)\b/,
    'RegExp.escape, Error.isError, Math.sumPrecise': /\bRegExp\.escape\b|\bError\.isError\b|\bMath\.sumPrecise\b/,
    'bytes to text': /\.(?:toHex|toBase64)\(\)|\bUint8Array\.from(?:Hex|Base64)\b/,
    'requestIdleCallback': /\brequestIdleCallback\b/,
    'startViewTransition': /\.startViewTransition\b/,
};
/** Asked for only where it is there. */
const ASKED_FIRST = {
    'app.js': ['requestIdleCallback', /\(globalThis\.requestIdleCallback \?\? /],
    'lib/pageMotion.js': ['startViewTransition', /if \(typeof globalThis\.document\?\.startViewTransition !== 'function'\) return;/],
};

test('no page asks for what a browser it is built for does not know', () => {
    const root = new URL('../', import.meta.url);
    const files = readdirSync(root, { recursive: true }).filter((name) => /\.(?:vue|js)$/.test(name) && name !== 'platform/older.js');
    assert.ok(files.length > 1500, String(files.length));

    const asked = files.flatMap((name) => {
        const code = readFileSync(new URL(name, root), 'utf8').replace(/\/\*[\s\S]*?\*\/|(?<![:'"`\w])\/\/.*$/gm, '');
        const [may, where] = ASKED_FIRST[name] ?? [];
        if (may) assert.match(code, where, name);

        return Object.entries(NEWER).filter(([what, look]) => what !== may && look.test(code)).map(([what]) => `${name}: ${what}`);
    });
    assert.deepEqual(asked, []);
});
