<script setup>
/*
 * What was learned from the opportunities that ended: the sentence somebody left for the next one leads, and under it which one it was, what
 * came of it, why and what was decided. What was written then is not changed afterwards.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import { asWritten, inLocale, runs } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const TONES = { reached: 'positive', partly: 'warning', missed: 'danger', not_known: 'neutral' };
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.lessons.${key}`, values);
const { resource, meta, rows: found, set } = useStrategyList((ask, params) => ask('/opportunities/lessons', params));
const rows = computed(() => found.value.map((one) => ({
    key: one.id, name: inLocale(one.opportunity, 'title', locale.value), to: `/strategy/pipeline/${one.opportunity.id}?tab=work`, state: labelOf(one.outcome, locale.value), tone: TONES[one.outcome.value], quote: one.lesson,
    about: [
        word('because', { reasons: formatList(one.reasons.map((reason) => asWritten(reason)), locale.value) }), labelOf(one.chosen, locale.value) ? word('then', { what: labelOf(one.chosen, locale.value) }) : null,
        word(one.by ? 'by' : 'on', { name: one.by ? asWritten(one.by) : null, day: formatDate(one.on, locale.value) }),
    ].filter(Boolean),
})));
</script>

<template>
  <div><slot /></div>
  <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="resource">
    <ol v-if="rows.length > 0" class="lessons">
      <li v-for="one in rows" :key="one.key">
        <blockquote v-if="one.quote"><bdi :dir="runs(one.quote, locale)">{{ one.quote }}</bdi></blockquote>
        <p class="lessons__of"><OpenableName :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName><StatusChip :tone="one.tone" :label="one.state" /></p>
        <p v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</p>
      </li>
    </ol>
    <NothingYet v-else :text="word('none')" />
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
  </CenterRegion>
</template>

<style scoped>
.lessons { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr)); gap: var(--space-7) var(--space-6); margin: 0; padding: 0; list-style: none; }
.lessons li { display: grid; align-content: start; gap: var(--space-1); min-width: 0; }
.lessons blockquote { max-width: 34ch; margin: 0 0 var(--space-3); font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.lessons p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.lessons .lessons__of { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
</style>
