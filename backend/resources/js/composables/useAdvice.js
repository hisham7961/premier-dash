/*
 * A form that an advice on the staff opened: `?advice=` names the advice, and the server says what the form has in it and
 * why. Reading it changes nothing. Once the act of the form is done, `done` hands back the note that came with it, and
 * the server looks in its own records for what was carried out, so that the advice and the act lead to each other.
 */
import { shallowRef } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { refusalsOf } from '../lib/refusals.js';
import { saidIn } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { useWorkforceApi } from './useWorkforceView.js';

export function useAdvice() {
    const { t, locale } = useI18n();
    const [route, router, office] = [useRoute(), useRouter(), useWorkforceApi()];
    /** `{ key, kind, who, with, because: [{ en, ar }], filled, note }` as `GET quality/advice/{key}` tells it. */
    const advice = shallowRef(null);
    const key = /^[a-f0-9]{20}$/.test(String(route.query.advice ?? '')) ? String(route.query.advice) : null;

    /** @param {(advice: object) => void} open the form, which is opened for nobody whose advice is gone or closed */
    async function begin(open) {
        if (key === null) return;
        try {
            advice.value = (await office.get(`/quality/advice/${key}`)).data;
        } catch (error) {
            useUiStore().toast(error.status === 404 ? t('workforce.quality.advice.gone') : refusalsOf(error, t, locale.value)[0], 'info');

            return;
        }
        open(advice.value);
    }

    /** What speaks for it, a sentence each. */
    const reasons = () => (advice.value?.because ?? []).map((one) => saidIn(one, locale.value));

    async function done() {
        const note = advice.value?.note;
        advice.value = null;
        if (!note) return;
        try {
            await office.post('/quality/advice/carried-out', { note });
        } catch (error) {
            // The act itself is done and stands. Only its way back to the advice is missing, and that is said.
            useUiStore().toast(refusalsOf(error, t, locale.value)[0], 'info');
        }
    }
    /** The address no longer opens a form that was closed or carried out. */
    const leave = () => router.replace({ query: { ...route.query, advice: undefined, act: undefined, change: undefined } });

    return { key, advice, begin, reasons, done, leave };
}
