/* The pages the server draws itself carry their colours with them, and those are the colours of the product. */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');
const colours = (block) => Object.fromEntries([...block.matchAll(/--([\w-]+): (#[0-9a-f]{6,8});/g)].map(([, name, value]) => [name, value]));

const tokens = read('../../css/tokens.css');
const dark = colours(tokens.slice(tokens.indexOf(':root,'), tokens.indexOf(":root[data-theme='light'] {")));
const light = colours(tokens.slice(tokens.indexOf(":root[data-theme='light'] {"), tokens.indexOf(":root[data-theme='light'] .ink {")));

const plain = read('../../views/house/plain.blade.php');
const [night, rest] = plain.split('@media (prefers-color-scheme: light)');
const [day, house] = rest.split('.house {');

test('a page of the server has the colours of the product in both themes', () => {
    for (const [here, there] of [[colours(night), dark], [colours(day), light], [colours(house.split('}')[0]), dark]]) {
        assert.ok(Object.keys(here).length > 3);
        for (const [name, value] of Object.entries(here)) assert.equal(value, there[name], `--${name}`);
    }
});

test('what the server says itself is said in both languages and needs nothing of the program', () => {
    const pages = readdirSync(new URL('../../views/errors/', import.meta.url)).filter((name) => name !== 'layout.blade.php');
    for (const code of ['403', '404', '419', '429', '500', '503', '4xx', '5xx']) assert.ok(pages.includes(`${code}.blade.php`), code);
    for (const name of pages) {
        const page = read(`../../views/errors/${name}`);
        assert.match(page, /'arabic' => \['[^']*[\u0621-\u064a][^']*', '[^']*[\u0621-\u064a]/, name);
        assert.match(page, /'english' => \['[^'\u0621-\u064a]+', '[^'\u0621-\u064a]+/, name);
    }
    assert.doesNotMatch(read('../../views/errors/layout.blade.php'), /<script|@vite/);
});
