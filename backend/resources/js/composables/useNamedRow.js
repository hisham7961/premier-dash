/*
 * The row a link was about: `?task=7` on a list of work, `?act=3` on the register of decisions.
 *
 * The row carries the id `task:7`. It is brought into view once it is on the page, and a page can
 * say so where it is not: an entry that was followed to nowhere must not be looked for in silence.
 */
import { computed, nextTick, watch } from 'vue';
import { useRoute } from 'vue-router';

/**
 * @param {string} name what the address calls it
 * @param {() => Array<string>} rows the ids of the rows on the page, as `name:7`
 */
export function useNamedRow(name, rows) {
    const route = useRoute();
    const named = computed(() => (route.query[name] ? `${name}:${route.query[name]}` : null));
    const isThere = computed(() => named.value !== null && rows().includes(named.value));

    watch(isThere, async (found) => {
        if (!found) return;
        await nextTick();
        document.getElementById(named.value)?.scrollIntoView?.({ block: 'center' });
    }, { immediate: true });

    return { named, isThere };
}
