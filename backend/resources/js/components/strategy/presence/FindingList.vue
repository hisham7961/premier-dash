<script setup>
/* What was found on our sites, the most severe first. A fact, a possible issue and a question are told apart by their word. */
import { computed } from 'vue';
import PresenceList from './PresenceList.vue';
import RowsByKind from '../RowsByKind.vue';
import { inOneLine } from '../../../lib/legalDuty.js';
import { NATURE_TONES, SEVERITIES, SEVERITY_HUES, dayOf, labelOf } from '../../../lib/strategy/presence.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({
    /** The number of one site, or null for all of them. */
    site: { type: Number, default: null },
});
const { t, locale } = useI18n();
const word = (key) => t(`strategy.presence.findings.${key}`);
const list = useStrategyList((ask, params) => ask('/presence/findings', { ...params, ...(props.site === null ? {} : { place: props.site }) }), ['state', 'severity', 'nature'], { also: () => props.site, opens: { state: 'all' } });

const any = { value: '', label: t('strategy.presence.any') };
const filters = computed(() => [
    { key: 'state', label: t('strategy.presence.state'), options: [{ value: '', label: word('open') }, ...['cleared', 'set_aside', 'all'].map((value) => ({ value, label: word(value) }))] },
    { key: 'severity', label: t('strategy.presence.severity'), options: [any, ...SEVERITIES.map((value) => ({ value, label: t(`strategy.presence.severities.${value}`) }))] },
    { key: 'nature', label: t('strategy.presence.nature'), options: [any, ...Object.keys(NATURE_TONES).map((value) => ({ value, label: t(`strategy.presence.natures.${value}`) }))] },
]);
const seen = (one) => (one.first_seen_on === one.last_seen_on
    ? t('strategy.presence.seenOnce', { day: dayOf(one.first_seen_on, locale.value) })
    : t('strategy.presence.seen', { first: dayOf(one.first_seen_on, locale.value), last: dayOf(one.last_seen_on, locale.value) }));
const rowOf = (one) => ({
    key: one.id, name: sentenceOf(one.said, locale.value), to: one.link,
    about: [
        [inOneLine([labelOf(one.nature, locale.value), props.site === null ? one.place.host : null], locale.value), seen(one), one.state.value === 'open' ? null : labelOf(one.state, locale.value)].filter(Boolean).join('. '),
        one.asks_the_law ? t('strategy.presence.asksLaw') : null,
    ],
});
/** How severe they are is said once, at the head of those it is true of. */
const kindsOf = (rows) => SEVERITIES.map((severity) => ({ key: severity, name: t(`strategy.presence.severities.${severity}`), hue: SEVERITY_HUES[severity], open: severity === 'low', rows: rows.filter((one) => one.severity === severity).map(rowOf) }));
</script>

<template>
  <PresenceList :title="word('title')" :subtitle="word('subtitle')" :list="list" :filters="filters" :none="word('none')" :none-so="word('noneSo')" :opens-with="word('open')">
    <template #default="{ rows }"><RowsByKind pairs :kinds="kindsOf(rows)" /></template>
  </PresenceList>
</template>
