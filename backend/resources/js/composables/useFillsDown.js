/*
 * What stands under something that is still coming waits for it. It has its place from the first moment and is seen once what stands over it
 * has its own, so that nothing somebody has begun to read moves away under their eyes: a page fills from its head down.
 *
 *     useFillsDown(host);     // `host` holds an element for as long as the answer is on its way
 *
 * What follows it where it stands waits, and what follows the part of a column it stands in (`COLUMNS`, and in a hand every part of the page):
 * what stands beside something is seen at once. What has come is laid out before the rest is seen, two frames later. An answer that takes long
 * is not waited for: after `PATIENCE` the rest is seen without it. What has been seen stays: it is not taken away again when something over it
 * is asked anew. The rule itself is one line of `css/app.css`.
 */
import { onBeforeUnmount, watch } from 'vue';

/** What lays its parts under each other: the body of a page, a register, and a gripping pair where there is no room for it to grip. */
const COLUMNS = '.body, .reg, .gripping:not(.is-gripping)';
/** In a hand everything stands under each other. */
export const isInAHand = () => globalThis.matchMedia?.('(max-width: 640px)').matches === true;
/** What opens over a page has its own room and holds back nothing of the page, and neither does a piece in the outline of what will stand there. */
const APART = 'dialog, [role="dialog"], [role="menu"], aside, details, [aria-hidden="true"]';
const PATIENCE = 4000;

/** All that stands after it under the same parent. */
function after(node) {
    const rest = [];
    for (let one = node?.nextElementSibling; one; one = one.nextElementSibling) rest.push(one);

    return rest;
}
/** What somebody has had before their eyes. */
const seen = new WeakSet();
const isSeen = (one) => !one.closest('[data-coming] ~ *, [data-waits]');

/** How many things that are coming each part of a column holds. */
const held = new WeakMap();
const hold = (node) => { const some = held.get(node) ?? 0; held.set(node, some + 1); if (some === 0) node.setAttribute('data-coming', ''); };
const letGo = (node) => { const some = (held.get(node) ?? 1) - 1; held.set(node, some); if (some === 0) node.removeAttribute('data-coming'); };

/** In the frame in which something comes the rest goes to its place, and is seen in the one after it. */
const onceItStands = (act) => requestAnimationFrame(() => requestAnimationFrame(act));
/** What goes with the answer leaves what followed it waiting for as long. */
function leaveWaiting(el) {
    const rest = after(el);
    rest.forEach((one) => one.setAttribute('data-waits', ''));
    if (rest.length > 0) onceItStands(() => { rest.forEach((one) => one.removeAttribute('data-waits')); rest.filter(isSeen).forEach((one) => seen.add(one)); });
}

/** It, and the parts of the columns it stands in, from the nearest up to the page. */
export function partsHolding(el) {
    const page = el?.closest?.('main');
    if (!page || el.parentElement?.closest(APART)) return [];
    const parts = [el];
    const all = isInAHand();
    for (let node = el; node !== page; node = node.parentElement) if (node !== el && (all || node.parentElement.matches(COLUMNS))) parts.push(node);

    return parts;
}

export function useFillsDown(host) {
    let parts = [];
    let patience = null;
    const end = () => {
        clearTimeout(patience);
        const some = parts;
        parts = [];
        if (some.length > 0) onceItStands(() => { some.forEach(letGo); some.flatMap(after).filter(isSeen).forEach((one) => seen.add(one)); });
    };
    watch(host, (el) => {
        end();
        parts = partsHolding(el).filter((part) => !seen.has(part.nextElementSibling));
        parts.forEach(hold);
        if (parts.length > 0) patience = setTimeout(end, PATIENCE);
    }, { flush: 'post' });
    onBeforeUnmount(() => { if (parts.includes(host.value)) leaveWaiting(host.value); end(); });
}
