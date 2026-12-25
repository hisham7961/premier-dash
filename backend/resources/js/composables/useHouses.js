/*
 * The houses of all offices the reader may open, with how many work in each now. They are asked for when the
 * table with them is looked at, all of them however many pages they fill, and never where there is one office only.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { useWorkforceResource } from './useWorkforceView.js';
import { useWorkforceStore } from '../stores/workforce.js';

async function whole(ask) {
    const first = await ask('/houses');
    const rest = Array.from({ length: Math.max(0, (first.meta?.last_page ?? 1) - 1) }, (_, index) => ask('/houses', { page: index + 2 }));

    return { ...first, data: [first, ...await Promise.all(rest)].flatMap(({ data }) => data) };
}

/** @param {import('vue').Ref<boolean>} isShown */
export function useHouses(isShown) {
    const store = useWorkforceStore();
    const router = useRouter();
    const hasHouses = computed(() => store.offices.filter(store.isOpenFor).length > 1);
    const resource = useWorkforceResource(whole, { of: 'mine', ready: () => isShown.value && hasHouses.value });
    const houses = computed(() => resource.data.value?.data ?? []);
    const open = (house) => { if (house) router.push(house.to); };

    return { hasHouses, resource, houses, open };
}
