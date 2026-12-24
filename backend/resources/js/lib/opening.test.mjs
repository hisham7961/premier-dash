import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';
import ar from '../i18n/ar.js';
import en from '../i18n/en.js';
import { withWhatIsHidden } from './opening.js';

const HERE = new URL('..', import.meta.url).pathname;
const pages = readdirSync(HERE, { recursive: true }).filter((one) => one.endsWith('.vue')).map((one) => [one, readFileSync(join(HERE, one), 'utf8')]);

/** A register with two entries that ended and none that did not. */
function register() {
    const questions = [];
    const loader = async (ask, asked) => {
        questions.push(asked);

        return asked.state === 'all' ? { data: [{ id: 1 }], meta: { total: 2, last_page: 2 } } : { data: [], meta: { total: 0, last_page: 1 } };
    };

    return { questions, ask: withWhatIsHidden(loader, { state: 'all' }) };
}

test('a list that opens narrowed and finds nothing says how many its opening hides', async () => {
    const { questions, ask } = register();
    const answer = await ask(null, { words: 'a' });

    assert.deepEqual(answer, { data: [], meta: { total: 0, last_page: 1, hidden: 2 } });
    assert.deepEqual(questions[1], { words: 'a', state: 'all', page: undefined }, 'whatever else was chosen still holds');
});

test('a list that was narrowed by its reader is asked once, and hides nothing of its own', async () => {
    const { questions, ask } = register();

    assert.equal((await ask(null, { state: 'archived' })).meta.hidden, undefined);
    assert.equal((await ask(null, { state: 'all' })).data.length, 1);
    assert.equal(questions.length, 2);
});

test('when it cannot be asked what is hidden the list fails, and never says that there is nothing', async () => {
    const ask = withWhatIsHidden(async (_, asked) => { if (asked.state) throw new Error('away'); return { data: [], meta: {} }; }, { state: 'all' });

    await assert.rejects(() => ask(null, {}), /away/);
});

test('every list that opens narrowed says what it opens with', () => {
    const open = pages.filter(([, text]) => /use(Strategy|Legal)List\([^;]*opens: /s.test(text));

    assert.ok(open.length >= 20, `${open.length} lists open narrowed`);
    assert.deepEqual(open.filter(([, text]) => !/<(NothingHere|HiddenByOpening|PresenceList)[^\n]*:opens-with=/s.test(text)).map(([name]) => name), []);
    assert.deepEqual(pages.filter(([name, text]) => /<(NothingHere|PresenceList)[^\n]*:opens-with=/s.test(text) && !name.endsWith('PresenceList.vue') && !/opens: /.test(text)).map(([name]) => name), []);
});

test('both languages say it in every form a number takes', () => {
    assert.deepEqual(Object.keys(en.legal.view.hidden).sort(), ['one', 'other']);
    assert.deepEqual(Object.keys(ar.legal.view.hidden).sort(), ['few', 'many', 'one', 'other', 'two', 'zero']);

    for (const words of [en, ar]) for (const form of Object.values(words.legal.view.hidden)) assert.match(form, /\{opens\}/);
});
