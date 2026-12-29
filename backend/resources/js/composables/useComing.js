/*
 * Whether any of several answers is still on its way for the first time: their places are kept until it is not.
 *
 *     const isComing = useComing(year, waiting, counts);
 *
 * Each is what `useResource` gives, or `useCounts`. One nobody asked for is not on its way.
 */
import { computed } from 'vue';

export const useComing = (...all) => computed(() => all.some((one) => (one.isComing ? one.isComing.value : one.state.value === 'loading' && one.data.value === null)));
