/*
 * Whether two pieces of a composition stand beside each other and may grip: told to every `layout/Piece` under it, which then takes out
 * the corner its neighbour stands in.
 *
 *     const isWide = useGripping(host, 1080);      host is the element that holds the pair
 *     const isWide = useGripping(null);            the pieces under this one never grip
 *
 * `layout/Gripping` does the same for the first window of a page; this is for a part that lays out its own pair.
 */
import { onBeforeUnmount, onMounted, provide, ref } from 'vue';

export function useGripping(host, room = 1080) {
    const isWide = ref(false);
    let watching = null;
    const measure = () => { if (host?.value) isWide.value = host.value.offsetWidth >= room; };
    provide('gripping', isWide);
    if (host === null) return isWide;
    onMounted(() => { measure(); if (typeof ResizeObserver !== 'undefined' && host.value) { watching = new ResizeObserver(measure); watching.observe(host.value); } });
    onBeforeUnmount(() => watching?.disconnect());

    return isWide;
}
