/*
 * Whether what can be done on a page has room beside what the page is asked for, in the one row a small window has for both.
 *
 *     const hasRoom = useRoomInRow(acts);      // a ref to the element that holds the acts, wherever it stands
 *
 * Only beside a single choice: two of them share the row already, and a third is moved along. The mark of the kept views is no choice and
 * only takes its room. A choice whose name goes on in further lines gives way to the acts, down to where its words can still be read
 * (`LEAST`), and one that has a single line keeps its width. It is measured before anything is painted and
 * again when a name in the row or a word on a button turns out longer, so that an act that comes late does not push the page down. What is asked for
 * may come after the acts: it is measured as wide as it is without them, for beside them it has given way already.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

/** The edges of the row and what holds the two apart. */
const EDGES = 32;
const GAP = 8;

const together = (widths) => widths.reduce((sum, one) => sum + one + GAP, -GAP);

/** So narrow a choice may become whose name takes several lines: the longest word of a company's name beside the mark of the list. */
export const LEAST = 148;

/** Whether acts of these widths stand beside what is asked for, and the mark of the kept views, in a row this wide. */
export const fitsBeside = (acts, asked, width, marks = []) => acts.length > 0 && asked.length < 2 && together(acts) + together(asked) + together(marks) + (marks.length > 0 ? GAP : 0) + EDGES <= width;

/** Up to the next whole pixel: a name that lacks half of one loses its last letters. */
const widths = (nodes) => nodes.map((node) => Math.ceil(node.getBoundingClientRect().width));

/** What stands in a part of the row, seen through whatever has no box of its own. */
const held = (part) => [...(part?.children ?? [])].flatMap((node) => (getComputedStyle(node).display === 'contents' ? [...node.children] : [node])).filter((node) => node.offsetWidth > 0);
/** Its name may take several lines there (`.shell__scope` in `App.vue`). */
const givesWay = (node) => node.matches('.choice, .scope > .pill');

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
        const asked = held(row);
        const kept = held(document.querySelector('#row-kept'));
        for (const node of [...own, ...asked, ...kept]) watched?.observe(node);
        const needs = widths(asked).map((width, at) => (givesWay(asked[at]) ? Math.min(width, LEAST) : width));
        const marks = widths(kept);
        if (acts.value) acts.value.style.display = shown;
        hasRoom.value = fitsBeside(taken, needs, document.documentElement.clientWidth, marks);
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
