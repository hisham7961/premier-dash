/*
 * How wide a drawing stands, for the few things that depend on it: how many names fit, and which of two shapes it takes.
 *
 * All drawings are watched together and told before the window is painted, so that a page that takes its two columns a moment after
 * it came never shows a drawing in the shape it is about to leave. Every one of them is looked at before the first is told: the page
 * is laid out once for all of them. A drawing that grows taller with its new width is watched again from the next picture on.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';

const drawings = new Map();
let watching = null;

function look(entries) {
    const changed = entries.map(({ target }) => [target, target.clientWidth])
        .filter(([target, wide]) => wide > 0 && drawings.has(target) && drawings.get(target).value !== wide);
    for (const [target, wide] of changed) {
        watching.unobserve(target);
        drawings.get(target).value = wide;
    }
    if (changed.length > 0) requestAnimationFrame(() => { for (const [target] of changed) if (drawings.has(target)) watching.observe(target); });
}

export function useWidth(host, first = 640) {
    const width = ref(first);
    let el = null;
    onMounted(() => {
        el = host.value;
        if (!el) return;
        if (el.clientWidth) width.value = el.clientWidth;
        if (typeof ResizeObserver === 'undefined') return;
        watching ??= new ResizeObserver(look);
        drawings.set(el, width);
        watching.observe(el);
    });
    onBeforeUnmount(() => {
        if (!el) return;
        drawings.delete(el);
        watching?.unobserve(el);
    });

    return width;
}
