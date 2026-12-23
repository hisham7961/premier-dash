/*
 * Whether a tax register is turned off for the entity on show: it is read as before, and takes nothing
 * new but what ends a liability. `components/legal/tax/RegisterAtRest.vue` says so on its pages.
 */
import { computed } from 'vue';
import { useLegalEntityStore } from '../stores/legalEntities.js';

export function useResting(register) {
    const directory = useLegalEntityStore();

    return computed(() => (directory.entity?.parts_resting ?? []).includes(register));
}
