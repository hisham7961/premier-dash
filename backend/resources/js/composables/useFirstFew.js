import { computed, ref, toValue } from 'vue';

/**
 * The first rows of a long list, and whether the others were asked for.
 *
 * Whoever uses it puts first what decides: what is late, refused or unknown is never what is folded
 * away without a word.
 *
 * @param rows   the list, as a getter
 * @param most   how many are in view until somebody asks for the others; null for all of them
 * @param named  the place of a row that an address names, which is in view from the start
 */
export function useFirstFew(rows, most, named = -1) {
    const chosen = ref(null);
    /** One row more is not worth a press. */
    const isLong = computed(() => toValue(most) !== null && toValue(rows).length > toValue(most) + 1);
    const all = computed(() => chosen.value ?? toValue(named) >= (toValue(most) ?? Infinity));

    return {
        isLong,
        all,
        shown: computed(() => (isLong.value && !all.value ? toValue(rows).slice(0, toValue(most)) : toValue(rows))),
        toggle: () => { chosen.value = !all.value; },
    };
}
