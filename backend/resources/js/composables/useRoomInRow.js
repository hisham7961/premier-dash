/*
 * Whether what can be done on a page has room beside what the page is asked for, in the one row a small window has for both.
 *
 *     const hasRoom = useRoomInRow(acts);      // a ref to the element that holds the acts, wherever it stands
 *
 * Only beside a single choice: two of them share the row already, and a third is moved along. It is measured before anything is painted and
 * again when a name in the row or a word on a button turns out longer, so that an act that comes late does not push the page down. What is asked for
 * may come after the acts: it is measured as wide as it is without them, for beside them it has given way already.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

/** The edges of the row and what holds the two apart. */
const EDGES = 32;
const GAP = 8;

const together = (widths) => widths.reduce((sum, one) => sum + one + GAP, -GAP);

/** Whether acts of these widths stand beside what is asked for in a row this wide. */
export const fitsBeside = (acts, asked, width) => acts.length > 0 && asked.length < 2 && together(acts) + together(asked) + EDGES <= width;

/** Up to the next whole pixel: a name that lacks half of one loses its last letters. */
const widths = (nodes) => nodes.map((node) => Math.ceil(node.getBoundingClientRect().width));

export function useRoomInRow(acts) {
    const hasRoom = ref(false);
    let watched = null;
    let comes = null;

    function measure() {
        const row = document.querySelector('#row-scope');
        const own = [...(acts.value?.children ?? [])].filter((node) => node.offsetWidth > 0);
        const taken = widths(own);
        const shown = acts.value?.style.display;
        if (acts.value) acts.value.style.display = 'none';
        const asked = [...(row?.children ?? []), ...(document.querySelector('#row-kept')?.children ?? [])].flatMap((node) => (getComputedStyle(node).display === 'contents' ? [...node.children] : [node]));
        for (const node of [...own, ...asked]) watched?.observe(node);
        const needs = widths(asked);
        if (acts.value) acts.value.style.display = shown;
        hasRoom.value = fitsBeside(taken, needs, document.documentElement.clientWidth);
    }

    onMounted(() => {
        if (!globalThis.ResizeObserver) return;
        watched = new ResizeObserver(measure);
        comes = globalThis.MutationObserver ? new MutationObserver(measure) : null;
        for (const row of document.querySelectorAll('#row-scope, #row-kept')) comes?.observe(row, { childList: true });
        // What the reader may do is often known after the page stands: the holder is empty until then.
        watch(acts, (holder) => { if (holder) { watched.observe(holder); comes?.observe(holder, { childList: true }); measure(); } }, { immediate: true, flush: 'post' });
    });
    onBeforeUnmount(() => {
        watched?.disconnect();
        comes?.disconnect();
    });

    return hasRoom;
}
