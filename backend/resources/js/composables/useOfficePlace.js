/*
 * Where in the house one is: outside before it, on one of its floors, or at the table with all houses. It stands
 * in the address as `at`, so that a view can be handed on and is found again. Which floor it opens on without
 * one is that of whoever is chosen, the house from outside where there is more than one floor, or the only one.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { floorOf, pickedIn } from '../lib/workforce/office.js';

const OUTSIDE = 'house';
export const HOUSES = 'houses';
/** The frame writes who was chosen into the address in the same moment, and goes first. */
const AFTER_THE_FRAME = 120;

export function useOfficePlace(picture, picked) {
    const [route, router] = [useRoute(), useRouter()];
    const named = () => (typeof route.query.at === 'string' ? route.query.at : null);
    const at = ref(named());
    let written = at.value;
    let timer = null;

    const floors = computed(() => picture.value?.layout?.floors ?? []);
    const has = (id) => floors.value.some((floor) => floor.id === id);
    const beginning = computed(() => {
        const chosen = pickedIn(picture.value, picked.value);
        const own = chosen === null ? null : chosen.room?.floor ?? floorOf(picture.value.layout, chosen.figure);

        return own ?? (floors.value.length > 1 ? OUTSIDE : floors.value[0]?.id ?? null);
    });
    /** `{ building, floor }`, always a floor that there is. */
    const place = computed(() => {
        const where = has(at.value) || (at.value === OUTSIDE && floors.value.length > 1) ? at.value : beginning.value;

        return { building: where === OUTSIDE, floor: where === OUTSIDE ? null : where };
    });

    function go({ building = false, floor = null }) {
        at.value = building ? OUTSIDE : floor;
    }
    /** From the table one comes back to where one was. */
    let before = null;
    const showsHouses = computed({
        get: () => at.value === HOUSES,
        set: (so) => { if (so) before = at.value; at.value = so ? HOUSES : before; },
    });

    // The address changed by itself: a link, or the way back.
    watch(named, (said) => { if (said !== null && said !== written) { at.value = said; written = said; } });
    watch([at, () => route.query], () => {
        clearTimeout(timer);
        if (at.value === named()) return;
        timer = setTimeout(() => {
            written = at.value;
            const { at: _, ...rest } = route.query;
            router.replace({ query: at.value === null ? rest : { ...rest, at: at.value }, hash: route.hash });
        }, AFTER_THE_FRAME);
        timer?.unref?.();
    });
    onBeforeUnmount(() => clearTimeout(timer));

    return { place, go, showsHouses };
}
