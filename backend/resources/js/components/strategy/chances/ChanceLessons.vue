<script setup>
/* What came of the opportunities that ended, and what was learned. What was written then is not changed afterwards. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import TablePager from '../../TablePager.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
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
    ],
})));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="resource">
    <RowList v-if="rows.length > 0" :rows="rows" />
    <NothingYet v-else :text="word('none')" />
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
  </CenterRegion>
</template>
