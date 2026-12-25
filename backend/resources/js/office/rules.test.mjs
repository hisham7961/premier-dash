import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { problemsOfLayout } from './plan.js';

// The same file is read by `LayoutRulesTest` in PHP, so that the server and the engine never hold two laws.
const { layout, cases } = JSON.parse(readFileSync(new URL('../../../tests/fixtures/office-layouts.json', import.meta.url), 'utf8'));

function changed({ set = {}, drop = [] }) {
    const copy = structuredClone(layout);
    const at = (path) => {
        const keys = path.split('.');
        return [keys.slice(0, -1).reduce((from, key) => from[key], copy), keys.at(-1)];
    };

    for (const [path, value] of Object.entries(set)) {
        const [holder, key] = at(path);
        holder[key] = value;
    }

    for (const path of drop) {
        const [holder, key] = at(path);
        holder.splice(Number(key), 1);
    }

    return copy;
}

for (const one of cases) {
    test(`the engine says of ${one.name} what the server says`, () => {
        assert.deepEqual(problemsOfLayout(changed(one)), one.lines);
    });
}
