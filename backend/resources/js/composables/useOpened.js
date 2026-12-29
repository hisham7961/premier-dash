/*
 * The row of a register that is open beside it, and the record behind that row.
 *
 *     const { open, record, state, blocked, error, load } = useOpened('open', (id, signal) => records.order(id, signal));
 *     <ListAndReading v-model:chosen="open" … >
 *         <template #reading="{ item }"> … </template>
 *     </ListAndReading>
 *
 * Which row is open stands in the address, so a link leads to the very row and going back closes it (`useInAddress`).
 * The row carries only what a list needs; what the record says in full is asked for when it is opened, from the same
 * address the record's own page asks. Going from one row to the next asks again, and a row chosen twice does not.
 */
import { ref, watch } from 'vue';
import { useInAddress } from './useInAddress.js';
import { useResource } from './useResource.js';

/**
 * @param {string} name the word of the address that holds which row is open
 * @param {(id: string, signal: AbortSignal) => Promise<object>} loader
 */
export function useOpened(name, loader) {
    const open = useInAddress(name);
    /*
     * Which row is actually being read, which is not always the one in the address: in a wide window a register reads
     * its first row until somebody chooses another, and that first row is not put into the address — a page opened
     * from a link would otherwise push a row nobody asked for. `ListAndReading` says which it shows. Where it shows none there is no
     * record to ask for, whatever else on the page is asked again.
     */
    const reading = ref(open.value);
    const asked = useResource((signal) => loader(reading.value, signal), { also: () => reading.value, ready: () => reading.value !== null });

    /*
     * Nothing is thrown away when the register stops naming a row: a list that is being filtered, or a window that is
     * measured again, says "no row" for a frame, and a record that blanked on each of those would flicker between
     * itself and its own skeleton. What is in hand is only replaced when another row has answered, and whoever draws
     * it compares the record's own id with the row's before drawing it.
     */
    watch(reading, (id) => { if (id !== null && id !== undefined) asked.load(); }, { immediate: true });
    watch(open, (id) => { if (id !== null) reading.value = id; });

    return { open, reading, reads: (id) => { reading.value = id ?? null; }, ...asked };
}
