/*
 * The picture of the office a page belongs to: asked for once whole, and followed from then on by what
 * happened. Nothing is asked while the page is hidden. Where asking fails the last picture stays and says
 * that it is old. An answer that is about another office, or comes after the page was left, is dropped.
 */
import { onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { useWorkforceApi, useWorkforceResource, useWorkforceView } from './useWorkforceView.js';
import { followed } from '../lib/workforce/office.js';

const SLOWEST = 60;

/**
 * @param {(errand: {id: string, from: string, to: string, thing: string}) => void} [bring] what was handed over since the last answer, each once
 */
export function useOfficePicture(bring = () => {}) {
    const { scope } = useWorkforceView();
    const api = useWorkforceApi();
    const resource = useWorkforceResource((ask) => ask('/now'));
    const picture = shallowRef(null);
    const isOld = ref(false);
    let timer = null;
    let failures = 0;
    let asking = false;
    let isGone = false;

    const isOurs = (answer) => !isGone && answer?.office_id === scope.value?.id;

    function later() {
        clearTimeout(timer);
        if (isGone || picture.value === null) return;
        const pause = Math.min(SLOWEST, Math.max(2, picture.value.poll_after ?? 20) * 2 ** failures);
        timer = setTimeout(again, pause * 1000);
        // In a test nothing waits for it.
        timer?.unref?.();
    }

    async function again() {
        if (isGone || asking || picture.value === null || document.visibilityState === 'hidden') return;
        asking = true;
        try {
            const { seq, known } = picture.value;
            const { data } = await api.get('/events', { after: seq, known });
            if (!isOurs(data) || picture.value?.known !== known) return;
            if (data.resync) {
                const before = picture.value;
                await resource.load();
                // Told to ask for it whole and given nothing: what stands is as old as after any other failure.
                if (!isGone && picture.value === before) throw resource.error.value ?? new Error('No whole picture came.');
                return;
            }
            failures = 0;
            isOld.value = false;
            picture.value = followed(picture.value, data);
            data.errands?.forEach(bring);
        } catch (error) {
            if (isGone) return;
            // The office is not the reader's any more, or was turned off: the page says so in the place of the picture.
            if ([403, 404, 409].includes(error?.status)) { picture.value = null; resource.load(); return; }
            failures += 1;
            isOld.value = true;
        } finally {
            asking = false;
            later();
        }
    }

    watch(resource.data, (answer) => {
        if (!isOurs(answer?.data)) return;
        failures = 0;
        isOld.value = false;
        picture.value = answer.data;
        later();
    }, { immediate: true, flush: 'sync' });

    const seen = () => { if (document.visibilityState !== 'hidden') again(); };
    onMounted(() => document.addEventListener('visibilitychange', seen));
    onBeforeUnmount(() => {
        isGone = true;
        clearTimeout(timer);
        document.removeEventListener('visibilitychange', seen);
    });

    return { picture, resource, isOld, again };
}
