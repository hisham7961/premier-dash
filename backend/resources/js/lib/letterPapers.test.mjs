import test from 'node:test';
import assert from 'node:assert/strict';
import { filed, isProof, noProof, provenBy } from './letterPapers.js';

const receipt = new File(['x'], 'receipt.pdf', { type: 'application/pdf' });
const refusal = (status, payload) => Object.assign(new Error('refused'), { status, payload });

test('a paper is filed with what is known of it, and is named by its number from then on', async () => {
    let sent = null;
    const id = await filed(receipt, { title: 'Receipt' }, async (form) => { sent = form; return { data: { id: 31 } }; });

    assert.equal(id, 31);
    assert.deepEqual([...sent.keys()], ['file', 'title']);
});

test('the same file sent twice is the paper already on file, and any other refusal is passed on', async () => {
    const twice = async () => { throw refusal(409, { problems: ['duplicate:file'], same_file_as: [{ id: 7 }] }); };
    assert.equal(await filed(receipt, {}, twice), 7);

    for (const cause of [refusal(422, { problems: ['unsupported:file'] }), refusal(409, { problems: ['quarantined:file'] }), refusal(0, null)]) {
        await assert.rejects(filed(receipt, {}, async () => { throw cause; }), cause);
    }
});

test('an event is shown by a paper, or by a receipt that says who gave it and when', async () => {
    const file = async () => 31;

    assert.equal(isProof(noProof()), false);
    assert.deepEqual(await provenBy({ ...noProof(), file: receipt }, file), { proof_document_id: 31 });
    assert.deepEqual(await provenBy({ ...noProof(), from: 'document', document: '12' }, file), { proof_document_id: 12 });

    const given = { ...noProof(), from: 'reference', reference: ' EX-1 ', party: 'Example Post', on: '2026-12-20' };
    assert.equal(isProof(given), true);
    assert.deepEqual(await provenBy(given, file), { proof_reference: 'EX-1', proof_party: 'Example Post', proof_received_on: '2026-12-20' });
    for (const missing of ['reference', 'party', 'on']) assert.equal(isProof({ ...given, [missing]: '' }), false, missing);
});
