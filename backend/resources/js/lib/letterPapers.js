/*
 * The papers that go with a letter: the letter itself, and what shows that something happened to it.
 *
 * Every one of them is filed in the register first, by the one way in for a file, and is then named
 * by its number.
 */
import { documentForm } from './documentUpload.js';

/**
 * The number of a paper on file: filed now, or the one already there when the same file came before.
 *
 * @param {(form: FormData) => Promise<{data: {id: number}}>} add files it
 */
export async function filed(file, fields, add) {
    try {
        const { data } = await add(documentForm(file, fields));

        return data.id;
    } catch (cause) {
        const same = cause?.status === 409 ? cause.payload?.same_file_as?.[0] : null;
        if (!same) throw cause;

        return same.id;
    }
}

/** What a dialog starts with when it asks for something that shows an event. */
export const noProof = () => ({ from: 'file', file: null, document: '', reference: '', party: '', on: '' });

/** Whether enough was given to show it. The server decides whether it does. */
export function isProof(proof) {
    if (proof.from === 'file') return proof.file !== null;
    if (proof.from === 'document') return proof.document !== '';

    return proof.reference.trim() !== '' && proof.party.trim() !== '' && proof.on !== '';
}

/**
 * The proof as the server takes it: the number of a paper, or a receipt with who issued it and when.
 *
 * @param {(file: File) => Promise<number>} file files a paper and answers with its number
 */
export async function provenBy(proof, file) {
    if (proof.from === 'file') return { proof_document_id: await file(proof.file) };
    if (proof.from === 'document') return { proof_document_id: Number(proof.document) };

    return { proof_reference: proof.reference.trim(), proof_party: proof.party.trim(), proof_received_on: proof.on };
}
