import test from 'node:test';
import assert from 'node:assert/strict';
import { acceptedKinds, changedFields, documentForm, isTooLarge, sizeOf } from './documentUpload.js';

const file = (bytes = 'words', name = 'licence.pdf') => new File([bytes], name, { type: 'application/pdf' });

test('a paper goes up with what was filled in, and what was left blank is not sent as an answer', () => {
    const form = documentForm(file(), {
        title: 'Trade licence', title_ar: '', reference: null, authority_id: 2, expires_on: undefined, allow_duplicate: false,
    });

    assert.deepEqual([...form.keys()], ['file', 'title', 'authority_id']);
    assert.equal(form.get('file').name, 'licence.pdf');
    assert.equal(form.get('authority_id'), '2');
});

test('keeping a second copy on purpose travels as a yes the server reads', () => {
    assert.equal(documentForm(file(), { allow_duplicate: true }).get('allow_duplicate'), '1');
});

test('only what a person changed is sent, and an emptied box says there is none', () => {
    const before = { title: 'Licence', authority_id: 2, expires_on: '2027-01-31', reference: null };

    assert.deepEqual(changedFields(before, { title: 'Licence', authority_id: '2', expires_on: '2027-01-31', reference: '' }), {});
    assert.deepEqual(changedFields(before, { title: 'Trade licence', authority_id: '', expires_on: '2027-01-31', reference: 'EX-1' }), {
        title: 'Trade licence', authority_id: null, reference: 'EX-1',
    });
});

test('a file is too large by the size the server states, and not before the server has stated one', () => {
    assert.equal(isTooLarge({ size: 11 }, { max_bytes: 10 }), true);
    assert.equal(isTooLarge({ size: 10 }, { max_bytes: 10 }), false);
    assert.equal(isTooLarge({ size: 10 ** 9 }, null), false);
});

test('the chooser offers the kinds of file the server reads', () => {
    assert.equal(acceptedKinds({ accepted_extensions: ['pdf', 'png'] }), '.pdf,.png');
    assert.equal(acceptedKinds(null), '');
});

test('a size is given in the unit a person would use, and a small file is never nothing', () => {
    assert.deepEqual(sizeOf(120), { unit: 'legal.document.about.kilobytes', n: 1 });
    assert.deepEqual(sizeOf(819 * 1024), { unit: 'legal.document.about.kilobytes', n: 819 });
    assert.deepEqual(sizeOf(1.4 * 1024 * 1024), { unit: 'legal.document.about.megabytes', n: 1.4 });
});
