<script setup>
/* Every search that left for the company, by the moment it left: its words, where each is from, whom it was put to, what came back and what it cost. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import SentWords from './SentWords.vue';
import TablePager from '../../TablePager.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { paidOf, whereOf } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

/** `onlySome`: where there are none, nothing is drawn. */
const props = defineProps({ onlySome: { type: Boolean, default: false } });
const { t, tn, locale } = useI18n();
const { resource, rows, meta, set } = useStrategyList((ask, params) => ask('/research/searches', { per_page: 10, ...params }), [], { under: 'words' });
const word = (key) => t(`strategy.look.searches.${key}`);

/** Those that were sent in one moment are of one search: the moment, and what is so for all of them, is said over them. */
const groups = computed(() => {
    const some = new Map();
    for (const one of rows.value) {
        const at = one.asked_at ? formatDateTime(one.asked_at, locale.value) : word('notYet');
        some.set(at, [...(some.get(at) ?? []), one]);
    }

    return [...some].map(([name, searches]) => {
        const told = searches.map((one) => [said(one.state, locale.value), one.cost === null ? word('free') : paidOf({ [one.currency]: one.cost }, locale.value)]);
        const [state, cost] = [0, 1].map((at) => (new Set(told.map((each) => each[at])).size === 1 ? told[0][at] : null));

        return { key: name, name, notes: [state, cost].filter(Boolean), searches: searches.map((one, at) => ({
            key: one.id, words: one.words, origin: one.origin, isAmiss: Boolean(one.reason),
            about: [
                [whereOf(one, locale.value), one.state.code === 'answered' ? tn('strategy.look.run.hits', one.hits.length, { n: formatNumber(one.hits.length, { locale: locale.value }) }) : null, state ? null : told[at][0], cost ? null : told[at][1]].filter(Boolean).join('. '),
                said(one.reason, locale.value),
            ].filter(Boolean),
        })) };
    });
});
</script>

<template>
  <CenterRegion v-if="!props.onlySome || rows.length > 0 || resource.error.value !== null" :title="word('title')" :subtitle="word('subtitle')" :resource="resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
    <SentWords :groups="groups" :most="6" />
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
  </CenterRegion>
</template>
