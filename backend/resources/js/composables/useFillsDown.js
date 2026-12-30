/*
 * What stands under something that is still coming waits for it. It has its place from the first moment and is seen once what stands over it
 * has its own, so that nothing somebody has begun to read moves away under their eyes: a page fills from its head down.
 *
 *     useFillsDown(host);     // `host` holds an element for as long as the answer is on its way
 *
 * What follows it where it stands waits, and what follows the part of a column it stands in (`COLUMNS`): what stands beside something is seen
 * at once. An answer that takes long is not waited for: after `PATIENCE` the rest is seen without it. The rule itself is one line of
 * `css/app.css`.
 */
import { onBeforeUnmount, watch } from 'vue';

/** What lays its parts under each other: the body of a page and a register. */
const COLUMNS = '.body, .reg';
/** What opens over a page has its own room and holds back nothing of the page. */
const APART = 'dialog, [role="dialog"], [role="menu"], aside, details';
const PATIENCE = 4000;

/** How many things that are coming each part of a column holds. */
const held = new WeakMap();
const hold = (node) => { const some = held.get(node) ?? 0; held.set(node, some + 1); if (some === 0) node.setAttribute('data-coming', ''); };
const letGo = (node) => { const some = (held.get(node) ?? 1) - 1; held.set(node, some); if (some === 0) node.removeAttribute('data-coming'); };

/** It, and the parts of the columns it stands in, from the nearest up to the page. */
export function partsHolding(el) {
    const page = el?.closest?.('main');
    if (!page || el.closest(APART)) return [];
    const parts = [el];
    for (let node = el; node !== page; node = node.parentElement) if (node !== el && node.parentElement.matches(COLUMNS)) parts.push(node);

    return parts;
}

export function useFillsDown(host) {
    let parts = [];
    let patience = null;
    const end = () => { clearTimeout(patience); parts.forEach(letGo); parts = []; };
    watch(host, (el) => {
        end();
        parts = partsHolding(el);
        parts.forEach(hold);
        if (parts.length > 0) patience = setTimeout(end, PATIENCE);
    }, { flush: 'post' });
    onBeforeUnmount(end);
}
