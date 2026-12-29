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
    assert.deepEqual(open.filter(([, text]) => !/<(NothingHere|HiddenByOpening|PresenceList|TextList)[^\n]*:opens-with=|<LegalRegister\s(?:=>|[^>])*:opens-with=/s.test(text)).map(([name]) => name), []);
    assert.deepEqual(pages.filter(([name, text]) => /<(NothingHere|PresenceList)[^\n]*:opens-with=/s.test(text) && !name.endsWith('PresenceList.vue') && !/opens: /.test(text)).map(([name]) => name), []);
});

/** What a call is given, split at the commas that stand in no bracket and no text of it. */
function givenTo(text, from) {
    const given = [''];
    let depth = 0;
    let quote = null;

    for (let at = from; at < text.length; at++) {
        const sign = text[at];

        if (quote !== null) {
            quote = sign === quote && text[at - 1] !== '\\' ? null : quote;
        } else if (`'"\``.includes(sign)) {
            quote = sign;
        } else if (')]}'.includes(sign) && --depth < 0) {
            break;
        } else if ('([{'.includes(sign)) {
            depth++;
        } else if (sign === ',' && depth === 0) {
            given.push('');

            continue;
        }

        given[given.length - 1] += sign;
    }

    return given.filter((one) => one.trim() !== '');
}

test('what a list opens with stands where the list reads it', () => {
    const calls = pages.flatMap(([name, text]) => [...text.matchAll(/use(Strategy|Legal)List\(/g)].map((call) => [name, call[1] === 'Strategy' ? 3 : 4, givenTo(text, call.index + call[0].length)]));

    assert.ok(calls.length >= 40, `${calls.length} lists were looked at`);
    assert.deepEqual(calls.filter(([, most, given]) => given.length > most || given.slice(0, most - 1).some((one) => /\bopens: /.test(one))).map(([name]) => name), []);
});

test('both languages say it in every form a number takes', () => {
    assert.deepEqual(Object.keys(en.legal.view.hidden).sort(), ['one', 'other']);
    assert.deepEqual(Object.keys(ar.legal.view.hidden).sort(), ['few', 'many', 'one', 'other', 'two', 'zero']);

    for (const words of [en, ar]) for (const form of Object.values(words.legal.view.hidden)) assert.match(form, /\{opens\}/);
});
