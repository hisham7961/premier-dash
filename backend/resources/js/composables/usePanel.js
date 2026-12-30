/*
 * A panel of the statistics as another page draws it: the same address, asked again when the filters move. For a reader who may not
 * see it nothing is asked (`lib/figureRights.js`), and the page then leaves the drawing out.
 *
 * `byDay` is for what is booked on a day and has no hour, payments and invoices: a stretch of a day or two is asked for in
 * days, where the server would take hours of itself.
 *
 * `after` is for what stands under the first screen: it is asked for once that is true for the first time, so that the server
 * is not busy with the end of a page while somebody waits for its beginning. From then on it is asked with everything else.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { intelligence } from '../api/endpoints.js';
import { useFilterStore } from '../stores/filters.js';
import { useResource } from './useResource.js';
import { PANEL_WANTS, askIfOpen } from '../lib/figureRights.js';
import { formatBucket, formatDate } from '../lib/format.js';
import { inLocale } from '../lib/bilingual.js';
import { daysIn } from '../lib/intl.js';
import { today } from '../lib/legalRisk.js';
import { useI18n } from '../i18n/index.js';

export function usePanel(id, { byDay = false, after = null } = {}) {
    const filters = useFilterStore();
    const { locale } = useI18n();
    const read = useResource((signal) => askIfOpen(PANEL_WANTS[id] ?? [], () => intelligence.panel(id, {
        ...filters.analyticsQuery, ...(byDay && isWithinDays(filters.analyticsQuery, today()) ? { grain: 'day' } : {}),
    }, signal)));
    const isItsTurn = ref(after === null || after.value === true);
    onMounted(() => { if (isItsTurn.value) read.load(); });
    if (!isItsTurn.value) {
        const stop = watch(after, (is) => {
            if (!is) return;
            isItsTurn.value = true;
            read.load();
            stop();
        });
    }
    watch(() => filters.analyticsQuery, () => { if (isItsTurn.value) read.load(); }, { deep: true });
    const answer = computed(() => read.data.value?.data ?? null);
    const rows = computed(() => answer.value?.rows ?? []);
    const grain = computed(() => answer.value?.meta?.grain ?? 'day');
    const known = (metric) => (['ok', 'estimated'].includes(metric?.state) ? metric.value : null);
    /** The course of one figure, the oldest first. */
    const course = (metric) => [...rows.value].filter(({ bucket }) => bucket).sort((a, b) => a.bucket.localeCompare(b.bucket))
        .map(({ bucket, metrics }) => ({ key: bucket, name: nameOf(bucket, grain.value, locale.value), short: shortOf(bucket, grain.value, locale.value), value: known(metrics[metric]) }));

    return { read, answer, rows, grain, known, course, totals: computed(() => answer.value?.totals ?? {}), currency: computed(() => answer.value?.meta?.currency ?? null), decimals: computed(() => answer.value?.meta?.currency_decimals ?? 2), label: (def) => inLocale(def ?? {}, 'label', locale.value) };
}

const DAY = 86_400_000;
const stands = (on) => Date.parse(`${on}T00:00:00Z`);
/** Whether a stretch is one the server reads in days, or in hours where it is shorter: up to 62 days. */
export function isWithinDays({ range, start, end }, now) {
    if (range === 'custom') return (stands(end) - stands(start)) / DAY < 62;
    const month = Number(now.slice(5, 7)) - 1;
    const from = { this_quarter: month % 3, this_year: month, year_to_date: month }[range];

    return from === undefined ? !['last_90_days', 'last_180_days', 'last_365_days', 'last_quarter', 'last_year'].includes(range) : from < 2;
}

const dayOf = (bucket) => String(bucket).slice(0, 10);
/** The hour as a clock says it; the moments of the server are of the business's own clock. */
const hourOf = (bucket) => `${String(bucket).slice(11, 13)}:00`;
export const nameOf = (bucket, grain, locale) => (grain === 'hour' ? hourOf(bucket) : grain === 'day' ? formatDate(dayOf(bucket), locale) : formatBucket(bucket, grain, locale));
/** What fits under a column. */
export function shortOf(bucket, grain, language) {
    if (grain === 'hour') return hourOf(bucket);
    const at = new Date(`${dayOf(bucket)}T12:00:00Z`);
    if (grain === 'month') return daysIn(language === 'ar' ? 'ar-u-nu-latn' : 'en-GB', { month: language === 'ar' ? 'long' : 'short', timeZone: 'UTC' }).format(at);

    return daysIn(language === 'ar' ? 'ar-u-nu-latn' : 'en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(at);
}
