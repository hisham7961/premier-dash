/*
 * A number takes the noun after it in the form Arabic has for it, on the phone as on the web. The phone
 * writes the forms beside the sentence, `keyFew` and `keyMany` beside `key`; `Strings.plural` picks one.
 */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import test from 'node:test';
import web from './ar.js';

const HERE = new URL('../../../../mobile/lib/l10n/', import.meta.url);
const FORMS = { zero: 'Zero', one: 'One', two: 'Two', few: 'Few', many: 'Many' };

/** A mark that Dart writes by its number, such as the two that hold a figure and its sign together, is the mark itself on the phone. */
const unescaped = (words) => words.replace(/\\u\{?([0-9a-fA-F]{2,6})\}?/g, (_, code) => String.fromCodePoint(Number.parseInt(code, 16)));

/** The Arabic sentences of the phone by their key. */
const phone = new Map(['strings.dart', ...readdirSync(new URL('strategy/', HERE)).map((name) => `strategy/${name}`)].flatMap((name) => {
    const source = readFileSync(new URL(name, HERE), 'utf8');
    const arabic = source.slice(source.search(/^(?:const|final)[^\n]*(?:_ar|Ar)\b[^\n]*\{/m));

    return [...arabic.matchAll(/^ {2}'([\w.-]+)':\s*((?:'(?:[^'\\]|\\.)*'\s*)+),\n/gm)].map(([, key, value]) => [key, [...value.matchAll(/'((?:[^'\\]|\\.)*)'/g)].map((part) => unescaped(part[1])).join('')]);
}));

const onTheWeb = (key) => key.split('.').reduce((words, part) => words?.[part], web);
const isCounted = (words) => typeof words?.other === 'string' && ['two', 'few', 'many'].some((form) => typeof words[form] === 'string');

/** Said on the phone in another sentence, that has the number after a colon, has none, or names what is counted. */
const OTHERWISE = ['legal.tax.shapesWithoutValue', 'exports.waited.stay', 'freshness.failingBody', 'search.more'];

test('the phone has every form of a counted sentence that the web has, and from 11 to 99 in its words', () => {
    const counted = [...phone.keys()].filter((key) => isCounted(onTheWeb(key)) && !OTHERWISE.includes(key));
    const lacking = counted.flatMap((key) => {
        const words = onTheWeb(key);

        return Object.entries(FORMS).filter(([form]) => words[form] !== undefined && words[form] !== words.other && !phone.has(key + FORMS[form])).map(([form]) => `${key} ${form}`);
    });
    const differing = counted.filter((key) => onTheWeb(key).many !== undefined && (phone.get(`${key}Many`) ?? phone.get(key)) !== onTheWeb(key).many);

    assert.ok(counted.length > 400, `${counted.length} counted sentences were found`);
    assert.deepEqual(lacking, []);
    assert.deepEqual(differing, []);
});

test('a counted sentence only the phone has takes its noun in the form for 11 to 99 as well', () => {
    const own = [...phone.keys()].filter((key) => phone.has(`${key}Few`) && !isCounted(onTheWeb(key)));
    const wrong = own.filter((key) => {
        const noun = (phone.get(`${key}Many`) ?? phone.get(key)).match(/\{(?:n|count)\} ([^\s.،]+)/)?.[1];

        // `اً` is what the form asks for. A noun that ends in `ة` or `ء` is written alike in both, and `منها` counts none.
        return noun !== undefined && !/(?:[اأ]ً|[ةء]|ً[اى])$/.test(noun) && !/^من(?:ها|هم)?$/.test(noun);
    });

    assert.ok(own.length > 30);
    assert.deepEqual(wrong, []);
});
