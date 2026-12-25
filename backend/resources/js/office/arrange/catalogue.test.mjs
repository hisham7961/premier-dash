/** The catalogue is whole: every kind that can be put somewhere is offered once and has a small picture. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { FURNITURE } from '../plan.js';
import { CATALOGUE, alike } from './catalogue.js';

const folder = new URL('../../../office/pictures/', import.meta.url);
const kinds = Object.keys(FURNITURE).filter((k) => !FURNITURE[k].way).sort();

test('every kind of furniture is in one group and in no other', () => assert.deepEqual(Object.values(CATALOGUE).flat().sort(), kinds));

test('every kind has a picture of 4 by 3 under 6 KB, and no picture is left over', () => {
    for (const kind of kinds) {
        const file = new URL(`${kind}.webp`, folder);
        assert.ok(existsSync(file), `${kind}: node tools/office/pictures.mjs ${kind}`);
        const bytes = readFileSync(file);
        assert.ok(bytes.length > 500 && bytes.length < 6 * 1024, `${kind}: ${bytes.length}`);
        assert.equal(bytes.toString('latin1', 0, 4) + bytes.toString('latin1', 8, 16), 'RIFFWEBPVP8X', `${kind} has no ground`);
        const [w, h] = [24, 27].map((o) => bytes.readUIntLE(o, 3) + 1);
        assert.equal(w * 3, h * 4, `${kind}: ${w} by ${h}`);
    }
    assert.deepEqual(readdirSync(folder).sort(), kinds.map((k) => `${k}.webp`).sort());
});

test('a kind is exchanged within its group, never for itself', () => {
    assert.deepEqual(alike('sofa'), ['armchair', 'coffee_table', 'low_table_round', 'side_table']);
    assert.deepEqual(alike('lift'), []);
});
