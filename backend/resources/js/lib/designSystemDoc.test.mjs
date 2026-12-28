/*
 * The document and the stylesheet say the same thing.
 *
 * `docs/DESIGN_SYSTEM.md` tells whoever writes a page which token stands behind each former name, and `docs/design/SYSTEM.md`
 * names the tokens. A document that is wrong about a token is worse than none, because it is believed. So each row of the
 * table is held against `app.css`, and each token that is named has to exist. Prose is not checked.
 */
import { strict as assert } from 'node:assert';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { aliasOf, palette } from '../testing/palette.js';

const DOC = readFileSync(new URL('../../../../docs/DESIGN_SYSTEM.md', import.meta.url), 'utf8');
const TOKENS = JSON.parse(readFileSync(new URL('../../../../design/tokens.json', import.meta.url), 'utf8'));
const CSS = readFileSync(new URL('../../css/app.css', import.meta.url), 'utf8');

/** Every `| \`--name\` | \`--token\` |` row. */
const rows = [...DOC.matchAll(/^\|\s*`(--[a-z0-9-]+)`\s*\|\s*`(--[a-z0-9-]+)`\s*\|$/gm)].map(([, name, token]) => ({ name, token }));

test('each former name leads to the token the document says', () => {
    assert.ok(rows.length >= 40, `only ${rows.length} rows found: the table moved`);
    for (const { name, token } of rows) assert.equal(aliasOf(name), token, `${name}: the document says ${token}`);
});

test('no alias is left out of the document', () => {
    const block = CSS.slice(CSS.indexOf(':root,\n.ink {'), CSS.indexOf('/* A tile that keeps graphite'));
    const names = [...block.matchAll(/^\s*(--[a-z0-9-]+): var\(--[a-z0-9-]+\);/gm)].map(([, name]) => name);
    assert.deepEqual(names.filter((name) => !rows.some((row) => row.name === name)), []);
});

test('every token the document names exists, and has the value of its source', () => {
    const all = palette('dark');
    const named = [...DOC.matchAll(/`(--(?!check\b)[a-z][a-z0-9-]*)`/g)].map(([, name]) => name);
    assert.deepEqual([...new Set(named)].filter((name) => all[name] === undefined), []);

    for (const theme of ['dark', 'light']) {
        const seen = palette(theme);
        for (const [name, tone] of Object.entries(TOKENS.colour)) assert.equal(seen[`--${name}`], tone[theme], `${name} in ${theme}`);
    }
});
