/*
 * The invented answers of every block and every state, as the server sends them: written by
 * `EveryBlockIsWrittenDownTest` from the classes of the contract, and read here and by the phone.
 */
import { readFileSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const FOLDER = fileURLToPath(new URL('../../../tests/Fixtures/enterprise/blocks/', import.meta.url));

export const names = readdirSync(FOLDER).map((name) => name.replace('.json', ''));

/** One of them, new each time, so that a test may change its own. */
export const answerOf = (name) => JSON.parse(readFileSync(`${FOLDER}${name}.json`, 'utf8'));

/** The marks that keep a figure where it stands are for the eye: a test reads the words. */
export const plain = (text) => text.replace(/[\u2060\u2066-\u2069]/g, '').replaceAll('\u00a0', ' ');
