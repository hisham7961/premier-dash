/*
 * One of the things in a drawing, found by a mouse, a finger or the arrow keys.
 *
 * `chosen` stays; `near` is what the mouse is over for now. A mouse that presses opens the records of the thing where
 * there are some. A finger chooses first and opens with a second touch, or nobody could read a figure on a phone.
 */
import { computed, inject, ref } from 'vue';
import { routerKey } from 'vue-router';
import { useOpenable } from '../../composables/useOpenable.js';

/** Follows an address of this reader's. Outside of the application, where there is no router, nothing opens. */
export function useOpening() {
    const router = inject(routerKey, null);
    const opens = router ? useOpenable() : () => null;

    return { opens: (to) => (to ? opens(to) : null), open: (to) => { const found = to ? opens(to) : null; if (found) router.push(found); return found !== null; } };
}

/**
 * @param {object} options
 * @param {() => number} options.count
 * @param {import('vue').Ref<number|null>} options.chosen
 * @param {(event: PointerEvent, box: DOMRect) => number|null} options.find the thing at this place
 * @param {(index: number) => string|object|null} [options.to] its records
 * @param {() => boolean} [options.mirrored] whether the row begins at the right
 */
export function usePointer({ count, chosen, find, to = () => null, mirrored = () => false }) {
    const near = ref(null);
    /** The reader chose, and not the page before them. */
    const hasChosen = ref(false);
    const { open, opens } = useOpening();
    const at = computed(() => {
        const found = near.value ?? chosen.value;

        return found !== null && found >= 0 && found < count() ? found : null;
    });
    let isTouch = false;
    let wasAt = null;

    const placed = (event) => find(event, event.currentTarget.getBoundingClientRect());
    const choose = (index) => { hasChosen.value = true; chosen.value = index; near.value = null; };
    const step = (by) => choose(Math.min(count() - 1, Math.max(0, (at.value ?? (by > 0 ? -1 : count())) + by)));

    const on = {
        pointermove: (event) => {
            if (event.pointerType === 'mouse') near.value = placed(event);
            else if (event.buttons > 0 || event.pressure > 0) { const found = placed(event); if (found !== null) choose(found); }
        },
        pointerleave: () => { near.value = null; },
        pointerdown: (event) => {
            isTouch = event.pointerType !== 'mouse';
            wasAt = chosen.value;
            const found = placed(event);
            if (isTouch && found !== null) choose(found);
        },
        click: (event) => {
            const found = placed(event);
            if (found === null) return;
            if (isTouch && wasAt !== found) return;
            if (!open(to(found))) choose(found);
        },
        keydown: (event) => {
            const forward = mirrored() ? 'ArrowLeft' : 'ArrowRight';
            const backward = mirrored() ? 'ArrowRight' : 'ArrowLeft';
            const act = {
                [forward]: () => step(1), [backward]: () => step(-1), ArrowDown: () => step(-1), ArrowUp: () => step(1),
                PageUp: () => step(10), PageDown: () => step(-10), Home: () => choose(0), End: () => choose(count() - 1),
                Enter: () => { if (at.value !== null) open(to(at.value)); },
            }[event.key];
            if (!act || event.ctrlKey || event.metaKey || event.altKey) return;
            event.preventDefault();
            act();
        },
    };

    return { at, near, hasChosen, on, opens, open };
}
