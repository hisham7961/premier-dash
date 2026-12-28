/*
 * Dark greets whoever never chose. Whoever chose keeps the choice: a theme, or that of their device, also when the
 * device changes in the evening.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

const device = { matches: false, tell: null, addEventListener(_what, tell) { this.tell = tell; } };
const kept = new Map();
const drawn = {};

Object.assign(globalThis, {
    window: { location: { search: '' }, matchMedia: () => device, addEventListener() {} },
    localStorage: { getItem: (key) => kept.get(key) ?? null, setItem: (key, value) => kept.set(key, value) },
    document: { documentElement: { setAttribute: (name, value) => { drawn[name] = value; }, style: {} }, createElement: () => ({}) },
});

const { createPinia, setActivePinia } = await import('pinia');
const { useUiStore } = await import('./ui.js');

/** The device goes dark or light, and tells whoever listens. */
function deviceTurns(dark) {
    device.matches = dark;
    device.tell({ matches: dark });
}

function opened(chosen = null) {
    kept.clear();
    if (chosen) kept.set('premier.theme', chosen);
    device.matches = false;
    setActivePinia(createPinia());
    const ui = useUiStore();
    ui.watchConnectivity();
    ui.applyTheme();

    return ui;
}

test('dark greets whoever never chose, whatever their device says, and nothing is written down for them', () => {
    const ui = opened();
    assert.equal(ui.resolvedTheme, 'dark');
    assert.equal(drawn['data-theme'], 'dark');
    assert.equal(kept.size, 0);

    deviceTurns(true);
    deviceTurns(false);
    assert.equal(drawn['data-theme'], 'dark');
});

test('a page that follows the device is drawn again when the device goes dark, and back', () => {
    const ui = opened('system');
    assert.equal(ui.resolvedTheme, 'light');

    deviceTurns(true);
    assert.equal(ui.resolvedTheme, 'dark');
    assert.equal(drawn['data-theme'], 'dark');

    deviceTurns(false);
    assert.equal(drawn['data-theme'], 'light');
});

test('whoever chose a theme keeps it whatever the device does', () => {
    const ui = opened('light');

    deviceTurns(true);

    assert.equal(ui.resolvedTheme, 'light');
    assert.equal(drawn['data-theme'], 'light');
});
