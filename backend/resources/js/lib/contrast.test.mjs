/*
 * Every colour that carries words or marks where one stands, measured against the grounds it is printed on.
 *
 * `design/build.mjs` measures the tokens. This measures the names the pages are written in, each followed to its
 * colour, so that an alias that moves cannot take a pair below the line unnoticed: 4.5:1 for words, 3:1 for the edge
 * of a control and for a sign. It holds for both themes, and for the tile that keeps graphite on a light page.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { over, palette, ratio } from '../testing/palette.js';

const THEMES = ['dark', 'light', 'ink'].map((name) => [name, palette(name)]);
const GROUNDS = ['--surface', '--bg', '--surface-raised', '--surface-sunken'];
const source = (name) => readFileSync(new URL(`../components/${name}.vue`, import.meta.url), 'utf8');

/** Each of these inks on each of these grounds, in every theme. A tint is laid over what it stands on first. */
function holds(inks, grounds, least, under = '--surface') {
    for (const [theme, tokens] of THEMES) {
        for (const ink of inks) {
            for (const ground of grounds) {
                assert.ok(tokens[ink] && tokens[ground], `${ink} or ${ground} is missing in ${theme}`);
                const measured = ratio(tokens[ink], over(tokens[ground], tokens[under]));
                assert.ok(measured >= least, `${theme}: ${ink} on ${ground} is ${measured.toFixed(2)}:1, below ${least}:1`);
            }
        }
    }
}

test('what is written is readable on every ground', () => {
    holds(['--text', '--text-muted', '--text-subtle', '--brand-ink'], GROUNDS, 4.5);
});

test('a state is readable as a word on every ground and on its own tint', () => {
    for (const state of ['positive', 'warning', 'danger', 'info', 'neutral']) {
        holds([`--${state}-text`], ['--surface', '--bg', '--surface-raised'], 4.5);
        for (const under of ['--surface', '--bg']) holds([`--${state}-text`], [`--${state}-tint`], 4.5, under);
    }
});

test('what comes in and what goes out are readable wherever a change is written', () => {
    holds(['--in', '--out'], ['--surface', '--bg', '--surface-raised', '--surface-sunken'], 4.5);
});

test('the chosen thing carries its words', () => {
    holds(['--text-on-brand', '--on-bone'], ['--brand-600', '--brand-fill', '--brand-fill-hover', '--hero'], 4.5);
    holds(['--brand-800', '--brand-ink'], ['--brand-50', '--brand-100'], 4.5);
});

test('no component prints a fill as a word', () => {
    const offenders = [];
    const walk = (dir) => {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const at = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, dir);
            if (entry.isDirectory()) { walk(at); continue; }
            if (!entry.name.endsWith('.vue')) continue;
            readFileSync(at, 'utf8').split('\n').forEach((line, i) => {
                if (/(^|[^-])color:\s*var\(--(brand-600|brand-500|signal|body|line|edge)\)/.test(line)) offenders.push(`${entry.name}:${i + 1}`);
            });
        }
    };
    walk(new URL('../', import.meta.url));
    assert.deepEqual(offenders, [], 'a fill, a line and an edge are no ink: use --text, --text-2, --text-3 or --signal-ink');
});

test('the one act of a page and the act that cannot be undone carry their words, resting and under the pointer', () => {
    holds(['--on-signal'], ['--signal'], 7);
    holds(['--text-on-brand'], ['--danger-fill', '--danger-fill-hover'], 4.5);

    const button = source('UiButton');
    assert.match(button, /\.btn--signal \{[^}]*background:\s*var\(--signal\);[^}]*color:\s*var\(--on-signal\)/);
    // What leads where nothing waits for it stands on bone, and is read as well as the lime one.
    holds(['--on-bone'], ['--bone'], 7);
    assert.match(button, /\.btn--primary \{[^}]*background:\s*var\(--bone\);[^}]*color:\s*var\(--on-bone\)/);
    assert.match(button, /\.btn--danger \{[^}]*background:\s*var\(--danger-fill\);[^}]*color:\s*var\(--text-on-brand\)/);
    // The pointer paints the fill that was measured, and nothing is laid over either of them.
    assert.match(button, /\.btn--danger:hover[^{]*\{ background: var\(--danger-fill-hover\); \}/);
    assert.doesNotMatch(button, /filter:/);
    assert.doesNotMatch(button, /[;{]\s*opacity:/, 'made pale, its words are pale as well');

    // The other two are lit by a share of another colour, and are measured as they then stand.
    for (const [rank, fill, ink, least] of [['signal', '--signal', '--on-signal', 7], ['primary', '--bone', '--on-bone', 4.5]]) {
        const [, share, other] = new RegExp(`\\.btn--${rank}:hover[^{]*\\{ background: color-mix\\(in srgb, var\\(${fill}\\) (\\d+)%, (#fff|var\\(--edge\\))\\); \\}`).exec(button) ?? assert.fail(`what ${rank} is under the pointer is not known`);
        for (const [theme, tokens] of THEMES) {
            const lit = `rgba(${[1, 3, 5].map((at) => parseInt(tokens[fill].slice(at, at + 2), 16)).join(', ')}, ${share / 100})`;
            const measured = ratio(tokens[ink], over(lit, other === '#fff' ? '#ffffff' : tokens['--edge']));
            assert.ok(measured >= least, `${theme}: ${rank} under the pointer is ${measured.toFixed(2)}:1, below ${least}:1`);
        }
    }
});

test('a control at rest and under the pointer carries its words, on the page as on a tile', () => {
    for (const under of ['--bg', '--surface', '--surface-raised']) holds(['--text', '--text-muted'], ['--control', '--control-lit'], 4.5, under);
    assert.match(source('UiButton'), /\.btn--secondary \{[^}]*background:\s*var\(--control\);[^}]*color:\s*var\(--text\)/);
});

test('a sign on a fill of a state is seen', () => {
    holds(['--ink-on-fill'], ['--info', '--positive', '--warning', '--danger'], 4.5);
});

test('the sign of a banner is seen on the ground the banner has', () => {
    const banner = source('AlertBanner');
    assert.match(banner, /\.banner \{[^}]*background: var\(--up\)/);
    assert.match(banner, /\.banner__mark \{[^}]*color: var\(--text-2\)/);
    assert.doesNotMatch(banner, /(?:opacity|filter):/, 'the mark is seen as it was measured');
    assert.match(banner, /const MARKS = \{ info: 'info', success: 'check', warning: 'alert', danger: 'grave' \};/, 'and says how grave it is without its colour');
    for (const [tone, ink] of [['success', '--good'], ['warning', '--watch'], ['danger', '--critical']]) {
        assert.match(banner, new RegExp(`\\.banner--${tone} \\.banner__mark \\{ color: var\\(${ink}\\)`), tone);
    }
    holds(['--text-2', '--good', '--watch', '--critical'], ['--up'], 3);
});

test("a control's boundary clears 3:1 against the grounds it sits on", () => {
    holds(['--border-control'], [...GROUNDS, '--up', '--float'], 3); // Fields stand in sheets and menus as well.

    // The controls a reader types into or opens draw it, and agree: the rim of every hollow is that edge, and nothing thinner.
    assert.match(readFileSync(new URL('../components/ui/controls.css', import.meta.url), 'utf8'), /--well-rim: var\(--edge\);/);
    for (const component of ['UiInput', 'UiSelect', 'UiTextArea']) {
        assert.match(source(component), /border:\s*1px solid var\(--(border-control|edge|well-rim)\)/, `${component} does not bound its control`);
    }

    // The search has no line round it: its mark says what it is, and is seen like a word.
    assert.match(source('SearchBox'), /\.search__mark \{[^}]*color: var\(--text-3\)/);
    holds(['--text-3'], ['--tile', '--up'], 4.5);
});
