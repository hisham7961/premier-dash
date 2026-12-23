/*
 * The days something is made out of a company's own books for: its financial year so far, until
 * somebody chooses others.
 *
 * Days the server will not take leave the choice standing beside its sentence, so that they can be
 * put right. The answer is then null and nothing is drawn in its place.
 */
import { ref } from 'vue';
import { refusalsOf } from '../lib/refusals.js';
import { useI18n } from '../i18n/index.js';

/** @param {(entity: number, days: {from?: string, to?: string}, signal: AbortSignal) => Promise<object>} ask */
export function useBookDays(ask) {
    const { t, locale } = useI18n();
    const chosen = ref({});
    const answered = ref({ from: null, to: null });
    const refused = ref([]);
    /** The days as they stand in the two boxes. */
    const days = () => ({ from: chosen.value.from ?? answered.value.from, to: chosen.value.to ?? answered.value.to });

    async function load(entity, signal) {
        refused.value = [];

        try {
            const answer = await ask(entity, chosen.value, signal);
            answered.value = { from: answer.data.from, to: answer.data.to };

            return answer;
        } catch (error) {
            if (error?.status !== 422) throw error;
            refused.value = refusalsOf(error, t, locale.value);

            return null;
        }
    }

    return {
        load,
        days,
        refused,
        /** What the question depends on, for whoever asks it again. */
        asked: () => JSON.stringify(chosen.value),
        choose: (day) => { chosen.value = { ...days(), ...day }; },
        /** Back to the days the server chooses, for another company. */
        forget: () => { chosen.value = {}; answered.value = { from: null, to: null }; },
    };
}
