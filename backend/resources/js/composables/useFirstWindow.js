/*
 * Whether what stands here instead of an answer is all the page has to show, and how much of the window is left for it.
 *
 *     const { room, isLead, isLast } = useFirstWindow(host, () => props.state !== 'loading');
 *
 * `room` is the height it may take, or null where something else follows it, stands beside it or leaves it too little. `isLead` says that
 * nothing of weight stands over it either, so it is the lead of the page and has the piece of a lead for its ground; `isLast` that nothing
 * at all stands under it.
 *
 * On such a page what can be done stands with the sentence and not at the end of the row of pages: `actsAt` holds the place, `takeActs` gives it
 * (`frame/InBar.vue` reads it). There is one such place in a window.
 */
import { onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';

const LEAST = 300;
const UNDER = 180;
/** No taller than this: over a window that is stood on its end the sentence would lie far from its drawing. */
const MOST = 880;
const APART = 'dialog, [role="dialog"], [role="menu"], aside, details, table, form, .both';

/** Where the acts of the page stand while an empty page asks for them: an element, or null. */
export const actsAt = shallowRef(null);

const seen = (el) => el.offsetHeight > 0 && !el.matches('.sr-only') && (el.checkVisibility?.() ?? true);
const padding = (el, side) => Number.parseFloat(getComputedStyle(el)[side]) || 0;

/** What stands under it, how far its frames reach below it, and whether anything stands beside it. */
function around(el, main) {
    let under = 0;
    let isBeside = false;
    for (let node = el; node && node !== main; node = node.parentElement) {
        const own = node.getBoundingClientRect();
        for (const other of node.parentElement.children) {
            if (other === node || !seen(other)) continue;
            const { top, bottom, height } = other.getBoundingClientRect();
            if (top >= own.bottom - 1) under += height + 8;
            else if (bottom > own.top + 1 && height > 48 && getComputedStyle(other).position !== 'absolute') isBeside = true;
        }
        if (node !== el && !node.matches('.body')) under += padding(node, 'paddingBottom');
    }

    return { under, isBeside };
}

/** Whether it lies on a piece or a sheet that is there already, whose ground it then shares. */
function isOnGround(el, main) {
    for (let node = el.parentElement; node && node !== main; node = node.parentElement) {
        if (node.matches('.piece')) return true;
        const { backgroundImage, backgroundColor } = getComputedStyle(node);
        if (backgroundImage !== 'none' || !/^(transparent|rgba\(.*, 0\))$/.test(backgroundColor)) return true;
    }

    return false;
}

export function useFirstWindow(host, isAsked) {
    const room = ref(null);
    const isLead = ref(false);
    const isLast = ref(false);
    let watching = null;
    let watched = null;

    const measure = () => {
        const el = host.value;
        const main = el?.closest?.('main');
        if (!main || !isAsked() || el.closest(APART) || !el.offsetParent) { room.value = null; return; }
        const top = el.getBoundingClientRect().top + window.scrollY;
        const { under, isBeside } = around(el, main);
        const isGround = !isOnGround(el, main);
        const left = Math.min(MOST, Math.floor(window.innerHeight - top - under - (isGround ? 16 : 48)));
        // Once it has the window it keeps it when a keyboard takes some of it away: a form may be open over it.
        const least = room.value === null ? LEAST : LEAST / 2;
        const isAlone = !isBeside && under < UNDER && el.offsetWidth >= main.offsetWidth * 0.6;
        room.value = isAlone && left >= least ? left : null;
        isLead.value = room.value !== null && isGround;
        isLast.value = under < 24;
    };
    const begin = () => {
        const page = host.value?.closest?.('main');
        if (!page || page === watched || typeof ResizeObserver === 'undefined') return;
        watching?.disconnect();
        watched = page;
        watching = new ResizeObserver(measure);
        watching.observe(page);
        for (const one of page.children) watching.observe(one);
    };
    onMounted(() => { measure(); begin(); globalThis.window?.addEventListener?.('resize', measure); });
    watch([host, isAsked], () => { measure(); begin(); }, { flush: 'post' });
    onBeforeUnmount(() => { watching?.disconnect(); globalThis.window?.removeEventListener?.('resize', measure); });

    return { room, isLead, isLast };
}

/** Takes the acts of the page while `place` holds an element and nothing else is offered there. Says whether it has them. */
export function takeActs(place) {
    const isTaking = ref(false);
    const give = () => { if (isTaking.value) actsAt.value = null; isTaking.value = false; };
    watch(place, (el) => { give(); if (el && actsAt.value === null && el.childElementCount === 0) { isTaking.value = true; actsAt.value = el; } }, { flush: 'post' });
    onBeforeUnmount(give);

    return isTaking;
}
