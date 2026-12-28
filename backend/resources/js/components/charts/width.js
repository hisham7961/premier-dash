/* How wide a drawing stands, for the few things that depend on it: how many names fit, and which of two shapes it takes. */
import { onBeforeUnmount, onMounted, ref } from 'vue';

export function useWidth(host, first = 640) {
    const width = ref(first);
    let watching = null;
    onMounted(() => {
        const el = host.value;
        if (!el) return;
        if (el.clientWidth) width.value = el.clientWidth;
        if (typeof ResizeObserver === 'undefined') return;
        watching = new ResizeObserver(() => requestAnimationFrame(() => { if (el.clientWidth && el.clientWidth !== width.value) width.value = el.clientWidth; }));
        watching.observe(el);
    });
    onBeforeUnmount(() => watching?.disconnect());

    return width;
}
