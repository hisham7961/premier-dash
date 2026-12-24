import { computed, ref, watch } from 'vue';

/**
 * A list of which the first page came with something else, and the pages after it one press away.
 *
 * @param {() => Array} first what came with the answer
 * @param {(page: number) => Promise<Array>} read the rows of one page, the first being page 1
 * @param {(row: object) => unknown} [idOf] what a row is known by: one that moved to a later page is shown once
 */
export function useTheRest(first, read, idOf = (row) => row.id) {
    const more = ref([]);
    const page = ref(1);
    const rows = computed(() => {
        const known = new Set(first().map(idOf));

        return [...first(), ...more.value.filter((row) => !known.has(idOf(row)) && known.add(idOf(row)))];
    });

    watch(first, () => { more.value = []; page.value = 1; });

    return {
        rows,
        async next() {
            const of = first();
            const found = await read(page.value + 1);
            // The answer they belong to may have been read again in the meantime.
            if (of === first()) { more.value = [...more.value, ...found]; page.value += 1; }
        },
    };
}
