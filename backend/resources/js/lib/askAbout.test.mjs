/*
 * What travels with a contextual question.
 *
 * The shape is a contract between three parties: this client, the Flutter client, and the
 * server's `Subjects` resolver. The Dart side builds the same object in
 * `mobile/lib/data/ask_about.dart`, and `mobile/test/ask_about_test.dart` asserts the same
 * keys against the same inputs — if one of the two drifts, one of the two test files fails.
 *
 * The things these tests are really protecting are the three absences: no label, no question
 * text, and no company list. Each of them would work, which is why each of them needs a test
 * saying it must not be there.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

const { askContext, canAskAbout, intentsFor, intentLabel, kindNoun } = await import('./askAbout.js');

const filters = {
    range: 'last_30_days',
    start: null,
    end: null,
    companies: [4, 7],
    currency: 'KWD',
    tax: 'excluding',
};

const capabilities = {
    ask_about: {
        kinds: ['product', 'dashboard'],
        intents: {
            product: ['analyse', 'explain_change', 'compare_year', 'risks'],
            dashboard: ['analyse', 'explain_change', 'compare_year', 'risks'],
            customer: ['analyse'],
        },
        labels: { analyse: 'Analyse this', risks: 'What should worry me?' },
        nouns: { product: 'product', dashboard: 'dashboard' },
    },
};

test('a question from a record carries the kind, the id and the scope on screen', () => {
    assert.deepEqual(askContext({ kind: 'product', id: 412 }, filters), {
        kind: 'product',
        id: '412',
        range: { preset: 'last_30_days' },
        currency: 'KWD',
        tax: 'excluding',
    });
});

test('a custom period carries its two dates, and a preset carries none', () => {
    const custom = askContext(
        { kind: 'customer', id: '8' },
        { ...filters, range: 'custom', start: '2026-01-01', end: '2026-03-31' },
    );

    assert.deepEqual(custom.range, { preset: 'custom', start: '2026-01-01', end: '2026-03-31' });
    assert.deepEqual(askContext({ kind: 'customer', id: '8' }, filters).range, {
        preset: 'last_30_days',
    });
});

test('a subject that brings its own days is asked about in those, and nothing of the screen goes with it', () => {
    const range = { preset: 'custom', start: '2026-12-20', end: '2026-12-20' };

    assert.deepEqual(askContext({ kind: 'strategy_company', id: '7', range }, filters), { kind: 'strategy_company', id: '7', range });
});

test('the dashboard is asked about without an id, because no record is behind it', () => {
    const context = askContext({ kind: 'dashboard', id: null }, filters);

    assert.equal('id' in context, false);
    assert.equal(context.kind, 'dashboard');
});

test('the record is named by id alone — never by a label the client wrote', () => {
    const context = askContext({ kind: 'product', id: 412, label: 'Nitrile gloves' }, filters);

    // A label in the request is a caption the server cannot verify. It reads the name off the
    // record instead, and returns it on the stored question, which is what the chip draws.
    assert.equal('label' in context, false);
    assert.equal('reference' in context, false);
});

test('the companies are not sent at all', () => {
    const context = askContext({ kind: 'product', id: 412 }, filters);

    // The server intersects every question with the reader's own grants. A list here would be
    // either ignored or a claim — and a client that sends one invites the next reader of this
    // code to believe it was honoured.
    assert.equal('companies' in context, false);
    assert.equal('company_ids' in context, false);
});

test('no question text is composed on the client', () => {
    // The whole object, for every kind: there is no key anywhere in it that holds prose.
    for (const kind of ['product', 'customer', 'order', 'invoice', 'dashboard', 'report']) {
        const context = askContext({ kind, id: '1' }, filters);

        assert.deepEqual(
            Object.keys(context).filter((key) => !['kind', 'id', 'range', 'currency', 'tax'].includes(key)),
            [],
            `${kind} sent something beyond the subject and its scope`,
        );
    }
});

test('a contract is asked about by its number alone', () => {
    assert.deepEqual(askContext({ kind: 'agreement', id: 7, label: 'Supply agreement' }, filters), { kind: 'agreement', id: '7' });
});

test('a currency sitting on its default is left out rather than guessed', () => {
    const context = askContext({ kind: 'product', id: '1' }, { ...filters, currency: null });

    assert.equal('currency' in context, false);
});

test('only the kinds the server named draw a button', () => {
    assert.equal(canAskAbout(capabilities, 'product'), true);
    assert.equal(canAskAbout(capabilities, 'customer'), false);
    assert.equal(canAskAbout(capabilities, 'nonsense'), false);
});

test('a kind the reader may not open offers no actions, even when the catalogue lists some', () => {
    // `customer` has intents in the catalogue and is absent from `kinds`: this reader lacks the
    // permission. Reading the catalogue without checking the kinds would draw four buttons
    // that every one of them refuses.
    assert.deepEqual(intentsFor(capabilities, 'customer'), []);
    assert.deepEqual(intentsFor(capabilities, 'product'), [
        'analyse',
        'explain_change',
        'compare_year',
        'risks',
    ]);
});

test('nothing blows up before the capability report has arrived', () => {
    assert.equal(canAskAbout(null, 'product'), false);
    assert.deepEqual(intentsFor(undefined, 'product'), []);
    assert.equal(intentLabel(null, 'analyse'), 'analyse');
    assert.equal(kindNoun(null, 'product'), 'product');
});

test('the button label is the server’s word, in the reader’s language', () => {
    assert.equal(intentLabel(capabilities, 'risks'), 'What should worry me?');
    // An action the server offered but did not label falls back to its key rather than to a
    // sentence this file invented, so a missing label is visible instead of plausible.
    assert.equal(intentLabel(capabilities, 'compare_year'), 'compare_year');
});
