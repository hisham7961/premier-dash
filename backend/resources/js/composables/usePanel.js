/*
 * A panel of the statistics as another page draws it: the same address, asked again when the filters move. A reader who may not
 * see it gets nothing, and the page then leaves the drawing out.
 */
import { computed, onMounted, watch } from 'vue';
import { intelligence } from '../api/endpoints.js';
import { useFilterStore } from '../stores/filters.js';
import { useResource } from './useResource.js';
import { formatBucket, formatDate } from '../lib/format.js';
import { inLocale } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';

export function usePanel(id) {
    const filters = useFilterStore();
    const { locale } = useI18n();
    const read = useResource((signal) => intelligence.panel(id, filters.analyticsQuery, signal));
    onMounted(() => read.load());
    watch(() => filters.analyticsQuery, () => read.load(), { deep: true });
    const answer = computed(() => read.data.value?.data ?? null);
    const rows = computed(() => answer.value?.rows ?? []);
    const grain = computed(() => answer.value?.meta?.grain ?? 'day');
    const known = (metric) => (['ok', 'estimated'].includes(metric?.state) ? metric.value : null);
    /** The course of one figure, the oldest first. */
    const course = (metric) => [...rows.value].filter(({ bucket }) => bucket).sort((a, b) => a.bucket.localeCompare(b.bucket))
        .map(({ bucket, metrics }) => ({ key: bucket, name: nameOf(bucket, grain.value, locale.value), short: shortOf(bucket, grain.value, locale.value), value: known(metrics[metric]) }));

    return { read, answer, rows, grain, known, course, totals: computed(() => answer.value?.totals ?? {}), currency: computed(() => answer.value?.meta?.currency ?? null), decimals: computed(() => answer.value?.meta?.currency_decimals ?? 2), label: (def) => inLocale(def ?? {}, 'label', locale.value) };
}

const dayOf = (bucket) => String(bucket).slice(0, 10);
export const nameOf = (bucket, grain, locale) => (grain === 'day' ? formatDate(dayOf(bucket), locale) : formatBucket(bucket, grain, locale));
/** What fits under a column. */
export function shortOf(bucket, grain, language) {
    const at = new Date(`${dayOf(bucket)}T12:00:00Z`);
    if (grain === 'month') return new Intl.DateTimeFormat(language === 'ar' ? 'ar-u-nu-latn' : 'en-GB', { month: language === 'ar' ? 'long' : 'short', timeZone: 'UTC' }).format(at);

    return new Intl.DateTimeFormat(language === 'ar' ? 'ar-u-nu-latn' : 'en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(at);
}
