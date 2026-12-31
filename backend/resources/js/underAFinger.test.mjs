/*
 * `app.css` gives every link, button and summary a field for the finger, and draws it as their `::after`. A part that draws a mark
 * of its own there says where the mark stands, or on a phone it leaves its line.
 */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';

const here = new URL('./', import.meta.url);

test('a mark drawn after a link, a button or a summary says where it stands', () => {
    const parts = readdirSync(here, { recursive: true }).map(String).filter((name) => name.endsWith('.vue'));
    const drawn = parts.flatMap((name) => [...readFileSync(new URL(name, here), 'utf8').matchAll(/(?:^|[\s>}])(?:summary|button|a)(?:[.:[][^\s{,]*)?::after \{([^}]*content: [^}]*)\}/g)].map(([, rule]) => [name, rule]));

    assert.ok(drawn.length > 3, `${drawn.length} marks were found`);
    for (const [name, rule] of drawn) assert.match(rule, /position: (absolute|static|relative)/, name);
    for (const [name, rule] of drawn.filter(([, one]) => /inset-inline-end:/.test(one))) assert.match(rule, /inset-inline-start:/, `${name}: only one end is said, and the field gives the other`);
});
