/*
 * Whether something is narrower than so many letters. Counted in `rem`, for doubled letters leave as little room on a
 * wide screen as usual ones do on a phone.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';

/** @param {import('vue').Ref<HTMLElement|null>} host */
export function useRoomFor(host, rem) {
    const isNarrow = ref(false);
    let watcher = null;

    function measure() {
        const width = host.value?.clientWidth ?? 0;
        if (width > 0) isNarrow.value = width < rem * (Number.parseFloat(getComputedStyle(document.documentElement).fontSize) || 16);
    }
    onMounted(() => {
        measure();
        watcher = new ResizeObserver(measure);
        if (host.value) watcher.observe(host.value);
    });
    onBeforeUnmount(() => watcher?.disconnect());

    return isNarrow;
}
