/*
 * What a filter bar knows of the controls that stand in it. A list control says what is chosen in it and how it is taken
 * back; the bar shows the ones that stand out of sight as chips, and an empty table asks the bar to let everything in again.
 */
import { computed, inject, onBeforeUnmount, onMounted, provide, shallowReactive } from 'vue';

const BAR = Symbol('the filter bar around a control');

/** The bars of the page that stands there. A table looks among them for what keeps its rows away. */
const bars = shallowReactive(new Set());

export function useFilterBar() {
    const controls = shallowReactive(new Set());
    const bar = { controls };
    provide(BAR, bar);
    onMounted(() => bars.add(bar));
    onBeforeUnmount(() => bars.delete(bar));

    return controls;
}

/** Whether a part stands in a bar of filters, where no words stand over a field of search. */
export const useIsInBar = () => inject(BAR, null) !== null;

/** `control`: `{ el, label, said, clear }`, where `said` is a ref that is null while nothing is chosen. */
export function useNarrowingControl(control) {
    const bar = inject(BAR, null);
    if (bar === null) return;
    onMounted(() => bar.controls.add(control));
    onBeforeUnmount(() => bar.controls.delete(control));
}

export function useNarrowing() {
    const chosen = computed(() => [...bars].flatMap((bar) => [...bar.controls]).filter(({ said }) => said.value !== null));

    return { isNarrowed: computed(() => chosen.value.length > 0), clear: () => chosen.value.forEach((control) => control.clear()) };
}
