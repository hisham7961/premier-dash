/*
 * Sizes, spaces, corners, times and leadings come out of `design/tokens.json`. A page that writes one as a number is counted,
 * and the count may only fall: `node design/rewrite.mjs` turns new ones into tokens and keeps the lower number.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { count, kept, literalsOf, rewrite } from '../../../../design/rewrite.mjs';

const page = (css) => `<style scoped>\n${css}\n</style>\n`;

test('no page has more numbers of its own than before', () => {
    const now = count();
    const list = now.found.filter((one) => !one[3]).map(([path, , one]) => `${path}: ${one}`);
    assert.ok(now.open <= kept().open, `run node design/rewrite.mjs, or say in its exceptions why a number stays:\n${list.join('\n')}`);
    assert.ok(now.said <= kept().said, `${now.said} numbers stay with a reason, and there were ${kept().said}`);
});

test('a number becomes the nearest token, and what is a token stays', () => {
    const [before, after] = [
        page('.a { gap: 4px 10px; padding: 14px 16px; margin: -10px 0 0; font-size: 13.5px; line-height: 1.7; border-radius: 999px; font-weight: 650; }'),
        page('.a { gap: var(--space-1) var(--space-2); padding: var(--space-4) var(--space-4); margin: calc(-1 * var(--space-3)) 0 0; font-size: var(--type-1); line-height: var(--leading-body); border-radius: var(--corner-pill); font-weight: var(--weight-figure); }'),
    ];
    assert.equal(rewrite(before, 'pages/A.vue'), after);
    assert.equal(rewrite(after, 'pages/A.vue'), after);
    assert.deepEqual(literalsOf(after, 'pages/A.vue'), []);
    assert.equal(literalsOf(before, 'pages/A.vue').length, 6);
    assert.equal(rewrite(page('.b { padding: 2px var(--space-3); margin: 0 max(4px, var(--a)) 8px auto; }'), 'pages/B.vue'), page('.b { padding: var(--space-1) var(--space-3); margin: 0 max(4px, var(--a)) var(--space-2) auto; }'), 'beside a token as well');
});

test('how long something takes is a token, how long it waits is its own, and a sign of waiting keeps its turn', () => {
    const css = (value) => page(`.a { ${value}; }`);
    assert.equal(rewrite(css('transition: opacity 120ms var(--enter) 40ms, color 0.3s ease'), 'a.vue'), css('transition: opacity var(--time-quick) var(--spring) 40ms, color var(--time-slow) ease'));
    assert.equal(rewrite(css('animation: spin 700ms linear infinite'), 'a.vue'), css('animation: spin 700ms linear infinite'));
});

test('a tile has no line around it, and a comment is kept word for word', () => {
    assert.equal(
        rewrite(page('.a {\n    /* a; b: 3px */\n    background: var(--surface);\n    border: 1px solid var(--border);\n    border-radius: var(--radius-lg);\n}'), 'a.vue'),
        page('.a {\n    /* a; b: 3px */\n    background: var(--surface);\n    border-radius: var(--radius-lg);\n}'),
    );
});

test('a word that leads on has a line under it, and a button has none', () => {
    const around = (css) => `<template><router-link class="to" to="/">x</router-link><button class="act">y</button></template>\n${page(css)}`;
    assert.equal(rewrite(around('.to { color: var(--brand-ink); }\n.act { color: var(--brand-ink); }'), 'a.vue'), around('.to { color: var(--brand-ink); text-decoration-line: underline; }\n.act { color: var(--brand-ink); }'));
    assert.equal(rewrite(around('.to { color: var(--brand-ink); text-decoration: none; }'), 'a.vue'), around('.to { color: var(--brand-ink); text-decoration-line: underline; }'));
});
