import { test } from 'node:test';
import assert from 'node:assert/strict';
import { askFor, spokenIn, turner, wordsOf } from './words.js';

/** Words that come, or fail to, when the test says so. */
function later() {
    const many = [];
    const from = Object.fromEntries(['ar', 'en'].map((language) => [language, () => new Promise((come, fail) => { many.push({ language, come: () => come({ default: { said: language } }), fail: () => fail(new Error('gone')) }); })]));

    return { from, many };
}

test('the words of a language are asked for once, however often they are needed', async () => {
    const { from, many } = later();
    const words = askFor(from);
    const [one, two] = [words('ar'), words('ar')];
    assert.equal(many.length, 1);
    many[0].come();

    assert.deepEqual([await one, await two, await words('ar')], [{ said: 'ar' }, { said: 'ar' }, { said: 'ar' }]);
    assert.equal(many.length, 1);
});

test('what did not arrive is asked for again the next time', async () => {
    const { from, many } = later();
    const words = askFor(from);
    const one = words('en');
    many[0].fail();
    await assert.rejects(one, /gone/);

    const two = words('en');
    many[1].come();
    assert.deepEqual(await two, { said: 'en' });
});

test('a language that the owner added is read over English, and the two of the program over their own words', async () => {
    assert.deepEqual(['ar', 'en', 'fa'].map(spokenIn), ['ar', 'en', 'en']);
    assert.equal(typeof (await wordsOf('ar')).nav, 'object');
});

/** A page that turns, with the words of Arabic there. */
function page() {
    const { from, many } = later();
    const words = askFor(from);
    const [there, turned, told] = [new Set(['ar']), [], []];

    return {
        many, turned, told,
        turn: turner({ isThere: (locale) => there.has(locale), bring: async (locale) => { await words(locale); there.add(locale); }, turnTo: (locale) => turned.push(locale), tell: (locale) => told.push(locale) }),
    };
}

test('a page turns at once to a language whose words are there', () => {
    const { turn, turned, many } = page();
    turn('ar');

    assert.deepEqual([turned, many.length], [['ar'], 0]);
});

test('it stays as it is until the words of the other language have come', async () => {
    const { turn, turned, many } = page();
    const over = turn('en');
    assert.deepEqual(turned, []);
    many[0].come();
    await over;

    assert.deepEqual(turned, ['en']);
});

test('whoever chose again meanwhile keeps the last choice', async () => {
    const { turn, turned, many } = page();
    const over = turn('en');
    turn('ar');
    many[0].come();
    await over;

    assert.deepEqual(turned, ['ar']);
});

test('where the words do not arrive the page stays in its language and the reader is told', async () => {
    const { turn, turned, told, many } = page();
    const over = turn('en');
    many[0].fail();
    await over;

    assert.deepEqual([turned, told], [[], ['en']]);
});
