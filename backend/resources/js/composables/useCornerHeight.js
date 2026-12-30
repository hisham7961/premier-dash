import { onScopeDispose, ref, watch } from 'vue';

/**
 * How tall the corner of a record's head has to be for what stands in it, with its own padding and the gap to the head: `[corner, stands]`,
 * the ref of what stands there and the height `layout/RecordHead` takes.
 */
export function useCornerHeight(least = 134) {
    const corner = ref(null);
    const stands = ref(least);
    let measuring = null;
    watch(corner, (element) => {
        measuring?.disconnect();
        if (!element || typeof ResizeObserver === 'undefined') return;
        measuring = new ResizeObserver(() => { stands.value = Math.max(least, Math.ceil(element.offsetHeight) + 42); });
        measuring.observe(element);
    }, { flush: 'post' });
    onScopeDispose(() => measuring?.disconnect());

    return [corner, stands];
}
