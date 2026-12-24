/*
 * A file that may take longer than a page: the server writes a short one while its reader waits, and
 * answers with a row to ask after where a worker has to write it. Asked for the state of that row, and
 * never for the work again.
 */
import { onUnmounted, ref } from 'vue';
import { exportsApi } from '../api/endpoints.js';

const IN_FLIGHT = ['queued', 'running'];

export function useWaitedFile(every = 2000) {
    /** The row of the file being waited for, or of the last one that was: its state, and why it stopped. */
    const waited = ref(null);
    let left = false;
    onUnmounted(() => { left = true; });

    /** The row of the file once it is there, or null where it stopped or its reader left. */
    async function ready(made) {
        waited.value = null;
        let file = made.data;

        try {
            while (IN_FLIGHT.includes(file.status)) {
                waited.value = { ...file, hours: made.meta?.retention_hours ?? 48 };
                await new Promise((done) => { setTimeout(done, every); });
                if (left) return null;
                file = (await exportsApi.show(file.id)).data;
            }
        } catch (error) {
            // The file goes on being written. What failed is only the asking.
            waited.value = null;
            throw error;
        }

        if (waited.value !== null || !file.download_url) waited.value = file;

        return file.download_url ? file : null;
    }

    return { waited, ready };
}
