/*
 * One file at a time, fetched through the API so that the reader's own rights decide, and saved
 * under the name the server gave it. A refusal is said and not saved.
 */
import { ref } from 'vue';
import { saveResponse } from '../lib/download.js';
import { refusalsOf } from '../lib/refusals.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

export function useDownload() {
    const { t, locale } = useI18n();
    /** Which button is waiting. */
    const fetching = ref(null);

    async function download(fetch, name, key = name) {
        if (fetching.value !== null) return;
        fetching.value = key;

        try {
            await saveResponse(await fetch(), name);
        } catch (error) {
            useUiStore().toast(refusalsOf(error, t, locale.value)[0], 'danger');
        } finally {
            fetching.value = null;
        }
    }

    return { fetching, download };
}
