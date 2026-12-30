/*
 * One question to the engine of figures, for the days and companies of the page: which figures, by what, at which grain.
 *
 *     const { rows, totals, resource } = useQuestion(() => ({ metrics: ['invoiced_total'], dimensions: ['country'] }));
 *
 * It is asked when the page opens and whenever the filter moves. Where the reader may not have it nothing is asked (`lib/figureRights.js`),
 * `rows` stays empty, and the page leaves its place out. `after` is for what stands under the first window, as in `usePanel`: it is asked for once that is true.
 */
import { computed, ref, watch } from 'vue';
import { intelligence } from '../api/endpoints.js';
import { useResource } from './useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { FIGURE_WANTS, askIfOpen } from '../lib/figureRights.js';
import { useI18n } from '../i18n/index.js';

export function useQuestion(ask, { after = null } = {}) {
    const filters = useFilterStore();
    const { locale } = useI18n();
    const resource = useResource((signal) => {
        const question = { ...filters.analyticsQuery, dimensions: [], limit: 50, ...ask() };

        return askIfOpen(question.metrics.flatMap((one) => FIGURE_WANTS[one] ?? []), () => intelligence.query(question, signal));
    }, { immediate: after === null || after.value });
    const isItsTurn = ref(after === null || after.value);
    if (!isItsTurn.value) {
        const stop = watch(after, (is) => {
            if (!is) return;
            isItsTurn.value = true;
            resource.load();
            stop();
        });
    }
    watch(() => filters.query, () => { if (isItsTurn.value) resource.load(); }, { deep: true });
    const answer = computed(() => resource.data.value?.data ?? null);

    return {
        resource, answer,
        rows: computed(() => answer.value?.rows ?? []),
        totals: computed(() => answer.value?.totals ?? {}),
        /** The rows of a course come newest first; a drawing begins with the oldest. */
        course: computed(() => [...(answer.value?.rows ?? [])].filter(({ bucket }) => bucket).sort((a, b) => String(a.bucket).localeCompare(String(b.bucket)))),
        locale,
    };
}
