/*
 * How high a drawing stands in a piece that is higher than what it says: as high as the room left to it, up to a measure. The drawing
 * lies over its room and never makes it, so nothing around it moves when it has been measured.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * @param {import('vue').Ref<HTMLElement|null>} room the element the piece stretches
 * @param {() => number} least how high it stands where nothing is left over
 * @param {() => number} most 0 for a drawing that keeps its height
 */
export function useTall(room, least, most) {
    const height = ref(least());
    let watching = null;
    onMounted(() => {
        if (!room.value || most() === 0 || typeof ResizeObserver === 'undefined') return;
        const look = () => { height.value = Math.max(least(), Math.min(most(), room.value?.clientHeight ?? 0)); };
        look();
        watching = new ResizeObserver(look);
        watching.observe(room.value);
    });
    onBeforeUnmount(() => watching?.disconnect());

    return height;
}
