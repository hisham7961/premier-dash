/* The stretch of a long row that is drawn. A short row is drawn whole and has no strip under it. */
import { computed, ref, watch } from 'vue';

/** From so many on the marks of a row are too thin to be told apart on a screen of ordinary width. */
export const LONG = 62;

export function useSpan(count, { canZoom = () => true, first = () => null } = {}) {
    const isLong = computed(() => canZoom() && count() > LONG);
    const whole = () => [0, Math.max(0, count() - 1)];
    const begin = () => { const least = first(); return least !== null && isLong.value ? [Math.max(0, count() - least), Math.max(0, count() - 1)] : whole(); };
    const span = ref(begin());
    watch(count, () => { span.value = begin(); });
    /** Of a row as long as the whole one, what is drawn. */
    const cut = (row) => (isLong.value ? row.slice(span.value[0], span.value[1] + 1) : row);

    return { span, isLong, cut, from: computed(() => (isLong.value ? span.value[0] : 0)) };
}

/** The chosen one, counted from the beginning of what is drawn, and written back as counted from the beginning of all. */
export function within(at, from, count) {
    return computed({
        get: () => (at.value === null || at.value < from.value || at.value >= from.value + count() ? null : at.value - from.value),
        set: (index) => { at.value = index === null ? null : index + from.value; },
    });
}
