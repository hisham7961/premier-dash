/*
 * What becomes what when one page follows another.
 *
 * A tile that leads to a page grows into it, the mark of the dock and the name of the page go to their new places,
 * and the rest of the page fades. The browser does it (View Transitions); one that cannot shows the next page at
 * once, and so does anybody who asked for less movement.
 *
 *     movePages(router)                                  once, where the application starts
 *     <article data-grows="cash"> … <a href="/cash">     a tile, and the link in it
 *     <main data-page>                                   what the tile becomes; the frame of the page has it
 *
 * Nothing else has to be named. A name exists only while the pages change, so that two tiles never share one.
 */
import { nextTick } from 'vue';
import { TIME, motionAllowed } from './motion.js';

const PAGE = 'premier-page';

export const canMovePages = () => typeof globalThis.document?.startViewTransition === 'function' && motionAllowed();

const named = (el, name) => { if (el) el.style.viewTransitionName = name; };

/** The tile a link stands in, if the last thing pressed was such a link. */
function pressedTile() {
    let tile = null;
    globalThis.document.addEventListener('click', ({ target }) => {
        tile = target?.closest?.('a, button') ? target.closest('[data-grows]') : null;
        // Whatever was pressed belongs to the change of page that follows it at once, and to no later one.
        if (tile) globalThis.setTimeout(() => { tile = null; }, TIME.slow * 2);
    }, { capture: true });

    return () => { const found = tile?.isConnected ? tile : null; tile = null; return found; };
}

/** @param {import('vue-router').Router} router */
export function movePages(router) {
    if (typeof globalThis.document?.startViewTransition !== 'function') return;
    const taken = pressedTile();
    let shown = null;
    let isSeen = true;
    let leftUnseen = false;

    // An address that leads on by itself is left before anybody has seen it: nothing moves out of it, and the page it leads to comes at once.
    router.beforeEach(() => { leftUnseen = !isSeen; });
    router.beforeResolve((to, from) => {
        const tile = taken();
        // Another tab, period or filter of one page is the same page. The first page of all comes from nowhere.
        if (!canMovePages() || from.matched.length === 0 || to.path === from.path || leftUnseen) return undefined;
        const page = globalThis.document.querySelector('[data-page]');
        named(tile ? page : null, 'none');
        named(tile ?? page, PAGE);

        return new Promise((go) => {
            const change = globalThis.document.startViewTransition(async () => {
                const drawn = new Promise((then) => { shown = then; });
                go();
                // A page that fails or waits does not hold the old one still for longer than a page takes.
                await Promise.race([drawn, new Promise((then) => { globalThis.setTimeout(then, TIME.slow * 3); })]);
                named(tile, '');
                named(globalThis.document.querySelector('[data-page]'), PAGE);
            });
            const over = () => { named(globalThis.document.querySelector('[data-page]'), ''); named(tile, ''); named(page, ''); };
            change.finished.then(over, over);
            change.ready?.catch(() => {});
        });
    });
    router.afterEach(() => {
        nextTick(() => { shown?.(); shown = null; });
        isSeen = false;
        const { requestAnimationFrame: atTheNext } = globalThis;
        atTheNext(() => atTheNext(() => { isSeen = true; }));
    });
}
