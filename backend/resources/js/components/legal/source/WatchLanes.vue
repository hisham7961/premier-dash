<script setup>
/*
 * How long ago each source that is watched was read: a lane that ends today and begins on the day of the last reading. The day the next one
 * was due stands on it as a post, so a reading that is late runs past it. One that was never read is hatched from end to end.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { dayOn, formatDate } from '../../../lib/format.js';
import { daysBetween, inOneLine, said } from '../../../lib/legalDuty.js';
import { byUrgency, placeName } from '../../../lib/legalSources.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Sources as the list has them. Those nobody watches are left to whoever counts them. */
    sources: { type: Array, required: true },
    most: { type: Number, default: 8 },
});
const { t, locale } = useI18n();
const now = today();

const rows = computed(() => {
    const watched = byUrgency(props.sources.filter(({ health }) => health.code !== 'not_watched'), locale.value).slice(0, props.most).map((one) => ({
        ...one, age: one.last_succeeded_at ? Math.max(0, daysBetween(dayOn(one.last_succeeded_at), now)) : null,
    }));
    const most = Math.max(7, ...watched.flatMap(({ age, staleness_days: every }) => [age ?? 0, every ?? 0]));
    const share = (days) => `${Math.max(1.5, (days / most) * 100)}%`;

    return watched.map((one) => ({ ...one, reach: share(one.age ?? 0), due: one.staleness_days !== null && one.age !== null ? `${(one.staleness_days / most) * 100}%` : null }));
});
const wordOf = (row) => inOneLine([
    row.last_succeeded_at ? formatDate(row.last_succeeded_at, locale.value) : null,
    row.health.code === 'current' ? null : said(row.worded.health, locale.value),
], locale.value);
</script>

<template>
  <ul class="lanes" :aria-label="t('legal.source.lastRead')">
    <li v-for="row in rows" :key="row.id" :class="`is-${row.health.code}`">
      <p class="lanes__name"><OpenableName :to="{ name: 'legal.source', params: { source: row.id } }"><bdi>{{ inLocale(row, 'name', locale) }}</bdi></OpenableName>{{ ' ' }}<span>{{ placeName(row, locale) }}</span></p>
      <span class="lanes__way" aria-hidden="true">
        <i v-if="row.age === null" class="lanes__never hatched" />
        <i v-else class="lanes__age" :style="{ inlineSize: row.reach }" />
        <i v-if="row.due" class="lanes__due" :style="{ insetInlineEnd: row.due }" />
      </span>
      <span class="lanes__say">{{ isolateFigures(wordOf(row)) }}</span>
    </li>
  </ul>
</template>

<style scoped>
.lanes { container-type: inline-size; display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.lanes li { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 6fr) minmax(96px, auto); align-items: center; gap: var(--space-1) var(--space-4); }
.lanes__name { margin: 0; line-height: var(--leading-head); }
.lanes__name a { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.lanes__name span { display: block; font-size: var(--type-0); color: var(--text-2); }
.lanes__way { position: relative; display: block; block-size: 18px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.lanes__way i { position: absolute; inset-block: 0; border-radius: var(--corner-pill); }
.lanes__age { inset-inline-end: 0; min-inline-size: 18px; background: var(--sky-fill); }
.is-overdue .lanes__age, .is-out_of_reach .lanes__age, .is-withdrawn .lanes__age { background: var(--coral-fill); }
.lanes__never { inset-inline: 0; }
.lanes__way .lanes__due { inset-block: -5px; inline-size: 3px; border-radius: var(--corner-mark); background: var(--text); }
.lanes__say { font-size: var(--type-1); color: var(--text-2); }
.is-overdue .lanes__say, .is-out_of_reach .lanes__say, .is-withdrawn .lanes__say { font-weight: var(--weight-name); color: var(--text); }
/* The room of the piece decides, not the window: beside another piece a lane is as short as on a telephone. */
@container (max-width: 560px) { .lanes li { grid-template-columns: minmax(0, 1fr) auto; } .lanes__way { grid-row: 2; grid-column: 1 / -1; } }
</style>
