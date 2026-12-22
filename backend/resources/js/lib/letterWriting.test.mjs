import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window ??= {};
const { blank, gapText, isChanged, moved, openedForWriting, sourceName, writtenOut } = await import('./letterWriting.js');

const t = (key, values = {}, fallback = key) => (key.endsWith('undefined') ? fallback : [key, ...Object.values(values)].join(' '));
const draft = {
    paragraphs: [
        { kind: 'wording', text: 'To the office', text_ar: null, rests_on: [], supported: null },
        {
            kind: 'statement', text: 'Our licence is enclosed.', text_ar: 'نرفق رخصتنا.', supported: true,
            rests_on: [{ kind: 'document', document_id: 1, quote: 'Licence No: EX-1', page: 1, line: 2, sha256: 'ab', version: 3, title: 'Licence' }, { kind: 'letter', correspondence_id: 7 }, { kind: 'rule', rule_version_id: 12, title: 'Rule' }],
        },
        { kind: 'gap', text: null, text_ar: null, about: { for: 'demand' }, rests_on: [] },
    ],
};

test('a version opened and saved again sends the same words, and claims nothing about its sources', () => {
    const out = writtenOut(openedForWriting(draft));

    assert.deepEqual(out, [
        { kind: 'wording', text: 'To the office', text_ar: null, rests_on: [] },
        {
            kind: 'statement', text: 'Our licence is enclosed.', text_ar: 'نرفق رخصتنا.',
            rests_on: [{ kind: 'document', document_id: 1, quote: 'Licence No: EX-1' }, { kind: 'letter' }, { kind: 'rule', rule_version_id: 12 }],
        },
        { kind: 'gap', text: null, text_ar: null, about: { for: 'demand' }, rests_on: [] },
    ]);
    assert.equal(isChanged(openedForWriting(draft), openedForWriting(draft)), false);
});

test('writing in a gap, moving a paragraph and adding one are each a change', () => {
    const opened = openedForWriting(draft);
    const written = openedForWriting(draft);
    written[2].text = ' The statements follow in May. ';

    assert.equal(isChanged(opened, written), true);
    assert.equal(writtenOut(written)[2].text, 'The statements follow in May.');
    assert.equal(isChanged(opened, moved(opened, 0, 1)), true);
    assert.equal(isChanged(opened, [...opened, blank()]), true);
    assert.deepEqual(moved(['a', 'b', 'c'], 2, -1), ['a', 'c', 'b']);
    assert.deepEqual(moved(['a', 'b'], 0, -1), ['a', 'b']);
    assert.equal(openedForWriting(null).length, 1, 'there is always somewhere to begin');
});

test('a greeting carries no source, whatever it had before it became one', () => {
    const [, statement] = openedForWriting(draft);

    assert.deepEqual(writtenOut([{ ...statement, kind: 'wording' }])[0].rests_on, []);
});

test('a source is called by its name and version, and one withheld by that', () => {
    assert.equal(sourceName({ kind: 'document', title: 'Licence', title_ar: 'رخصة', version: 3 }, { t, locale: 'ar' }), 'legal.letter.reply.source.version \u2068رخصة\u2069 3');
    assert.equal(sourceName({ kind: 'letter' }, { t, locale: 'en' }), 'legal.letter.reply.source.letter');
    assert.equal(sourceName({ kind: 'document', withheld: true, title: null }, { t, locale: 'en' }), 'legal.letter.reply.source.withheld');
    assert.equal(gapText({ about: { for: 'missing_item', title: 'Audit', title_ar: 'التدقيق' } }, { t, locale: 'ar' }), 'legal.letter.reply.gapFor.missing_item \u2068التدقيق\u2069');
    assert.equal(gapText({ about: null }, { t, locale: 'en' }), 'legal.letter.reply.gapPlain');
});
