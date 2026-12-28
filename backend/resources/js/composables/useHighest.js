/*
 * Which column of a drawing is chosen before anybody points at one: the highest, which is what a reader looks for in the
 * days of a period. The last one, which `Columns` takes by itself, is the day that has only just begun.
 *
 *     const at = useHighest(columns);   <Columns v-model:at="at" :items="columns" … />
 */
import { ref, watch } from 'vue';

export function useHighest(items) {
    const at = ref(null);
    watch(items, (now) => {
        const highest = now.reduce((best, item, index) => (Number(item.value ?? 0) > Number(now[best]?.value ?? 0) ? index : best), -1);
        at.value = highest < 0 ? null : highest;
    }, { immediate: true });

    return at;
}
