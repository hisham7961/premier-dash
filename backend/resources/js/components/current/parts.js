/*
 * One part of a water singled out: by the mouse for as long as it is there, by a finger until it touches another place, and by the arrow
 * keys, for all of which the drawing is one stop of the tab key. Home and End go to the ends, Escape lets go.
 */
import { computed } from 'vue';

/**
 * @param {object} options
 * @param {import('vue').Ref<string|null>} options.near the key of the part
 * @param {() => Array<{key: string}>} options.parts in the order they are read
 * @param {() => boolean} [options.mirrored] whether the row begins at the right
 */
export function useParts({ near, parts, mirrored = () => false }) {
    let isTouch = false;
    const at = computed(() => parts().findIndex(({ key }) => key === near.value));
    const go = (index) => { const all = parts(); if (all.length > 0) near.value = all[Math.min(all.length - 1, Math.max(0, index))].key; };
    const step = (by) => go(at.value < 0 ? (by > 0 ? 0 : parts().length - 1) : at.value + by);

    return {
        at,
        told: computed(() => parts()[at.value] ?? null),
        /** For the part itself. */
        enter: (key) => { near.value = key; },
        /** For the drawing around the parts. */
        on: {
            pointerdown: (event) => { isTouch = event.pointerType !== 'mouse'; },
            pointerleave: (event) => { if (event.pointerType === 'mouse' || !isTouch) near.value = null; },
            focus: (event) => { if (event.target === event.currentTarget && near.value === null && event.currentTarget.matches?.(':focus-visible')) go(0); },
            blur: () => { near.value = null; },
            keydown: (event) => {
                const [forward, backward] = mirrored() ? ['ArrowLeft', 'ArrowRight'] : ['ArrowRight', 'ArrowLeft'];
                const act = { [forward]: () => step(1), [backward]: () => step(-1), ArrowDown: () => step(1), ArrowUp: () => step(-1), Home: () => go(0), End: () => go(parts().length - 1), Escape: () => { near.value = null; } }[event.key];
                if (!act || event.ctrlKey || event.metaKey || event.altKey) return;
                event.preventDefault();
                act();
            },
        },
    };
}
