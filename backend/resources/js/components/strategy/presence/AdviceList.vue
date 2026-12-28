<script setup>
/* The advice, by priority. What is supposed to come of each is named as supposed. */
import { computed } from 'vue';
import PresenceList from './PresenceList.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { RECORD_TONES, calledOf, labelOf } from '../../../lib/strategy/presence.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({
    /** `(id) => address` of one of them. */
    to: { type: Function, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.advice.${key}`, values);
const list = useStrategyList((ask, params) => ask('/presence/advice', params), ['state', 'area', 'asks_the_law', 'place'], { opens: { state: 'all' } });
const any = { value: '', label: t('strategy.presence.any') };
const filters = computed(() => [
    { key: 'state', label: t('strategy.presence.state'), options: [{ value: '', label: word('live') }, ...['proposed', 'taken', 'done', 'dropped', 'past', 'all'].map((value) => ({ value, label: word(value) }))] },
    { key: 'area', label: word('area'), options: [any, ...['site', 'content', 'reputation'].map((value) => ({ value, label: word(`areas.${value}`) }))] },
    { key: 'asks_the_law', label: word('law'), options: [any, { value: '1', label: word('lawOnly') }] },
]);
const rows = computed(() => list.rows.value.map((one) => ({
    key: one.id, name: sentenceOf(one.said, locale.value), to: props.to(one.id), state: labelOf(one.state, locale.value), tone: RECORD_TONES[one.state.value],
    about: [
        `${word('priority', { n: formatNumber(one.priority, { locale: locale.value }) })}. ${word('effort', { effort: labelOf(one.effort, locale.value) })}`,
        sentenceOf(one.supposed_effect, locale.value),
        one.asks_the_law ? t('strategy.presence.asksLaw') : null,
        formatList(calledOf(one.offers, list.meta.value?.called, locale.value), locale.value) || null,
    ],
})));
</script>

<template>
  <PresenceList :title="word('title')" :list="list" :filters="filters" :none="word('none')" :none-so="t('strategy.presence.findings.noneSo')" :opens-with="word('live')">
    <p v-if="list.filters.value.place" class="note">{{ word('ofOneSite') }} <UiButton size="sm" variant="ghost" @click="list.set({ place: null })">{{ word('ofAll') }}</UiButton></p>
    <RowList :rows="rows" />
  </PresenceList>
</template>

<style scoped>
.note { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
