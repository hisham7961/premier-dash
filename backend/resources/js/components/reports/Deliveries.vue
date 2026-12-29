<script setup>
/*
 * What arrives by itself: when, of what, and how the last one went. The day of each is seen among the days it falls in, and one that was
 * left out says why.
 */
import StatusChip from '../StatusChip.vue';
import Tile from '../layout/Tile.vue';
import UiButton from '../UiButton.vue';
import { formatDate } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

defineProps({ rows: { type: Array, required: true }, reportOf: { type: Function, required: true }, whenOf: { type: Function, required: true } });
const emit = defineEmits(['toggle', 'edit', 'remove']);
const { t, locale } = useI18n();
const deliveryTone = { delivered: 'positive', skipped: 'warning', failed: 'danger', running: 'info' };

/** The days of a delivery drawn: every day of a week, one of the week, or one of the month, the quarter or the year in tenths. */
function daysOf({ cadence, weekday, day_of_month: day }) {
    if (cadence === 'daily') return { of: 7, on: [0, 1, 2, 3, 4, 5, 6] };
    if (cadence === 'weekly') return { of: 7, on: [weekday ?? 0] };

    return { of: 28, on: [(day ?? 1) - 1] };
}

</script>

<template>
    <Tile :wide="12" :title="t('reports.deliveriesTitle')" :period="String(rows.length)">
        <ul class="deliveries">
            <li v-for="row in rows" :key="row.id" class="delivery" :class="{ 'delivery--held': !row.enabled }">
                <!-- The days of a delivery, as the week or the month it falls in. -->
                <span class="delivery__days" :class="`delivery__days--${row.cadence}`" aria-hidden="true"><i v-for="n in daysOf(row).of" :key="n" :class="{ 'is-on': daysOf(row).on.includes(n - 1) }" /></span>
                <div class="delivery__what">
                    <h3><bdi>{{ row.name }}</bdi></h3>
                    <p><span>{{ reportOf(row) }}</span> <span>{{ row.format.toUpperCase() }}</span></p>
                </div>
                <p class="delivery__when">{{ whenOf(row) }}</p>
                <p v-if="row.last_status" class="delivery__last">
                    <StatusChip v-if="row.last_status !== 'delivered'" :tone="deliveryTone[row.last_status] ?? 'neutral'" :label="t(`reports.delivery.${row.last_status}`, {}, row.last_status)" />
                    <span v-else>{{ t(`reports.delivery.${row.last_status}`, {}, row.last_status) }}</span>
                    <span v-if="row.last_run_at">{{ formatDate(row.last_run_at, locale) }}</span>
                    <span v-if="row.last_late_since">{{ t('reports.deliveryLate', { date: formatDate(row.last_late_since, locale) }) }}</span>
                    <span v-if="row.last_reason"><bdi>{{ (locale === 'ar' ? row.last_reason_ar : row.last_reason) ?? row.last_reason }}</bdi></span>
                </p>
                <p v-else class="delivery__last">{{ t('reports.deliveryPending') }}</p>
                <div class="delivery__do">
                    <UiButton variant="ghost" size="sm" @click="emit('toggle', row)">{{ row.enabled ? t('reports.pause') : t('reports.resume') }}</UiButton>
                    <UiButton variant="ghost" size="sm" @click="emit('edit', row)">{{ t('app.edit') }}</UiButton>
                    <UiButton variant="ghost" size="sm" @click="emit('remove', row)">{{ t('app.delete') }}</UiButton>
                </div>
            </li>
        </ul>
    </Tile>
</template>

<style scoped>
.deliveries { display: grid; gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.delivery { display: grid; grid-template-columns: 96px minmax(0, 4fr) minmax(0, 3fr) minmax(0, 4fr) auto; align-items: center; gap: var(--space-1) var(--space-4); padding: var(--space-3); border-radius: var(--corner-inner); font-size: var(--type-1); }
.delivery:hover { background: var(--up); }
.delivery :is(h3, p) { margin: 0; }
.delivery h3 { font-size: var(--type-2); font-weight: var(--weight-name); }
.delivery p { color: var(--text-2); }
.delivery .delivery__when { font-weight: var(--weight-name); color: var(--text); }
.delivery--held :is(h3, .delivery__when) { color: var(--text-2); }
.delivery__days { display: grid; grid-template-columns: repeat(7, 1fr); gap: var(--space-1); }
.delivery__days i { aspect-ratio: 1; border-radius: var(--corner-mark); background: var(--rest); }
.delivery__days .is-on { background: var(--teal-hue); }
.delivery--held .delivery__days .is-on { background: var(--rest-lit); }
.delivery__last { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.delivery__do { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-1); }
@media (max-width: 1100px) { .delivery { grid-template-columns: 96px minmax(0, 1fr); } .delivery > :not(.delivery__days) { grid-column: 2; } .delivery__days { grid-row: 1 / span 2; } .delivery__do { justify-content: flex-start; } }
/* On a phone what can be done stands in one row under all of it. */
@media (max-width: 640px) { .delivery { grid-template-columns: 72px minmax(0, 1fr); } .delivery > .delivery__do { grid-column: 1 / -1; flex-wrap: nowrap; } .delivery__do > :deep(*) { flex: 1 1 0; padding-inline: var(--space-2); white-space: nowrap; } }
</style>
