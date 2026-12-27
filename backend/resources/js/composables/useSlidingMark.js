/*
 * The one mark of a row of choices, which goes from the choice before to the one now.
 *
 * It lies where the chosen child lies, so a row that wraps, scrolls or runs the other way needs nothing of its own. Its
 * place changes at once and only the way there is drawn, by `transform` alone; under reduced motion it is simply there.
 * Until it has been measured `ready` is false, and the row paints the chosen child itself.
 */
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { motionAllowed } from '../lib/motion.js';

/**
 * @param {import('vue').Ref<?HTMLElement>} row what holds the choices and the mark, and is what the mark is placed in
 * @param {import('vue').Ref<?HTMLElement>} mark
 * @param {() => unknown} chosen what changes when another one is chosen
 * @param {string} selector finds the chosen child in the row
 */
export function useSlidingMark(row, mark, chosen, selector) {
    const place = ref({});
    const ready = ref(false);
    let before = null;
    let watches = null;

    function lay(moves) {
        const at = row.value?.querySelector?.(selector);
        if (!at?.offsetWidth) {
            ready.value = false;
            before = null;

            return;
        }
        const now = { x: at.offsetLeft, y: at.offsetTop, w: at.offsetWidth, h: at.offsetHeight };
        place.value = { left: `${now.x}px`, top: `${now.y}px`, width: `${now.w}px`, height: `${now.h}px` };
        ready.value = true;
        if (moves && before && motionAllowed() && (before.x !== now.x || before.y !== now.y)) {
            const styles = getComputedStyle(row.value);
            mark.value?.animate?.(
                [{ transform: `translate(${before.x - now.x}px, ${before.y - now.y}px) scale(${before.w / now.w}, ${before.h / now.h})` }, { transform: 'none' }],
                { duration: parseFloat(styles.getPropertyValue('--time-base')) || 240, easing: styles.getPropertyValue('--spring').trim() || 'ease-out' },
            );
        }
        before = now;
    }

    onMounted(() => {
        lay(false);
        if (typeof ResizeObserver !== 'undefined' && row.value) {
            watches = new ResizeObserver(() => lay(false));
            watches.observe(row.value);
        }
        // A word is wider or narrower once its letters have come.
        document.fonts?.ready?.then(() => lay(false));
    });
    onBeforeUnmount(() => watches?.disconnect());
    watch(chosen, async () => {
        await nextTick();
        lay(true);
    });

    return { place, ready };
}
