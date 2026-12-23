/*
 * The keyboard and a dialog: it goes in, it stays in, only the dialog on top answers it, and
 * afterwards it is back where it was.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { legalEntities } from '../testing/legal.mjs';
import { inbox, roundList, work } from '../testing/legalWork.mjs';
import { goesAway, isOnTop, keepTabInside, standsOver } from '../lib/openDialogs.js';

/* ── Tab ───────────────────────────────────────────────────────────────────────────────── */

const thing = (over = {}) => ({ checkVisibility: () => true, focus() { document.activeElement = this; }, ...over });

function box(...things) {
    const it = thing({ querySelectorAll: () => things });
    it.contains = (one) => one === it || things.includes(one);

    return it;
}

/** Tab pressed with this in hand. Says what has the keyboard then, or that the browser goes on by itself. */
function tab(within, from, shiftKey = false) {
    const event = { key: 'Tab', shiftKey, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    document.activeElement = from;
    keepTabInside(event, within);

    return event.defaultPrevented ? document.activeElement : 'the next one';
}

test('Tab goes round inside, in both directions', () => {
    const [close, field, save] = [thing(), thing(), thing()];
    const form = box(close, field, save);

    assert.equal(tab(form, save), close);
    assert.equal(tab(form, close, true), save);
    assert.equal(tab(form, close), 'the next one');
    assert.equal(tab(form, save, true), 'the next one');

    // The dialog itself has the keyboard when it opens.
    assert.equal(tab(form, form), 'the next one');
    assert.equal(tab(form, form, true), save);
});

test('it comes back in from the page behind, and stays where nothing inside takes it', () => {
    const close = thing();

    assert.equal(tab(box(close), thing()), close);
    assert.equal(tab(box(close), null), close);

    const empty = box();
    assert.equal(tab(empty, empty), empty);
});

test('what is folded away is no end of it, and the choices of one group are one stop', () => {
    const [close, folded] = [thing(), thing({ checkVisibility: () => false })];
    assert.equal(tab(box(close, folded), close), close);

    const [yes, no] = ['yes', 'no'].map((value) => thing({ type: 'radio', name: 'answer', value }));
    assert.equal(tab(box(close, yes, no), yes), close);
    assert.equal(tab(box(close, thing({ type: 'radio', name: 'other' }), no), close), 'the next one');
});

test('another key is left alone', () => {
    const event = { key: 'Enter', preventDefault() { throw new Error('it was taken'); } };
    keepTabInside(event, box(thing()), null);
});

/* ── A dialog of a page ────────────────────────────────────────────────────────────────── */

const heard = new Set();
document.addEventListener = (name, act) => { if (name === 'keydown') heard.add(act); };
document.removeEventListener = (name, act) => heard.delete(act);

/** One press, told to every listener in turn. What one of them changed is drawn before the next one hears it. */
async function pressEscape(page, ...before) {
    const event = { key: 'Escape', shiftKey: false, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    for (const act of [...before, ...heard]) {
        act(event);
        await page.settle();
    }
}

const dialogs = (page) => page.all('div').filter((piece) => piece.props.role === 'dialog');

async function withDialog(look) {
    const page = await openPage('/legal/inbox', {
        permissions: ['legal.view', 'legal.manage_obligations'],
        answers: { '/legal/entities': legalEntities(), '/legal/inbox': inbox([work({ state: 'in_progress' })]), '/legal/standing-tasks': roundList() },
    });

    try {
        const stop = page.all('button').find((button) => /^Stop: /.test(button.props['aria-label'] ?? button.text()));
        assert.ok(stop, 'the page has work to stop');
        stop.focus();
        await page.fire(stop, 'click');
        assert.equal(dialogs(page).length, 1);
        await look(page, stop);
    } finally {
        page.close();
    }
}

test('the keyboard goes into a dialog that opens, and back to the button when it closes', async () => {
    await withDialog(async (page, stop) => {
        assert.ok(dialogs(page)[0].contains(document.activeElement));

        await pressEscape(page);
        assert.equal(dialogs(page).length, 0);
        assert.equal(document.activeElement, stop);
    });
});

test('one press closes the dialog on top, and the form beneath it stays with what was typed', async () => {
    await withDialog(async (page) => {
        // The question for the password, which the application asks over whatever is open.
        const question = {};
        standsOver(question);
        const answers = (event) => {
            if (!isOnTop(question)) return;
            event.preventDefault();
            goesAway(question);
        };

        await pressEscape(page, answers);
        assert.equal(isOnTop(question), false);
        assert.equal(dialogs(page).length, 1);

        await pressEscape(page, answers);
        assert.equal(dialogs(page).length, 0);
    });
});

test('a dialog beneath another one keeps still, whoever hears of the press first', async () => {
    await withDialog(async (page) => {
        const question = {};
        standsOver(question);

        await pressEscape(page);
        assert.equal(dialogs(page).length, 1);
        goesAway(question);
    });
});
