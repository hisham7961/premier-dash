<script setup>
/*
 * One channel beside those of confirmed competitors on the same network. A reaction stands beside ours only
 * for the same form of post and only where enough posts of both show it; elsewhere it says that it does not.
 */
import { computed } from 'vue';
import BesideLanes from '../BesideLanes.vue';
import CenterRegion from '../CenterRegion.vue';
import WebLink from './WebLink.vue';
import { countsOf, dayOf } from '../../../lib/strategy/presence.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

/** `GET /presence/channels/{place}`. */
const props = defineProps({ channel: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.channels.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const peers = computed(() => props.channel.beside_peers);
const all = computed(() => [{ key: 'ours', ...props.channel }, ...peers.value.map((one) => ({ key: `p${one.place_id}`, ...one }))]);
const parties = computed(() => all.value.map((one) => ({ key: one.key, isOurs: one.key === 'ours', name: one.key === 'ours' ? word('ours') : inLocale(one, 'name', locale.value) ?? one.address })));
const valuesOf = (of) => Object.fromEntries(all.value.map((one) => [one.key, one.rhythm === null ? { why: sentenceOf(one.why_not_read, locale.value) } : of(one.rhythm)]));
const topicOf = (key) => t(`strategy.presence.topics.${key}`);
const measures = computed(() => [
    { key: 'week', label: word('inTheMiddle'), values: valuesOf((rhythm) => ({ at: Number(rhythm.a_week), words: rhythm.a_week })) },
    { key: 'weeks', label: word('weeks'), most: 1, values: valuesOf((rhythm) => ({ at: rhythm.weeks_with_a_post / Math.max(1, rhythm.weeks), words: word('weeksOf', { some: count(rhythm.weeks_with_a_post), of: count(rhythm.weeks) }) })) },
    { key: 'pause', label: word('pause'), values: valuesOf((rhythm) => ({ at: rhythm.longest_pause_days, words: tn('strategy.presence.channels.pauseDays', rhythm.longest_pause_days) })) },
    { key: 'topics', label: word('topics'), values: valuesOf((rhythm) => ({ words: formatList(countsOf(rhythm.topics, topicOf, locale.value).slice(0, 3), locale.value) || null })) },
    ...props.channel.reactions.map((ours) => {
        const theirs = peers.value.map((one) => [one, one.reactions.find(({ format, metric }) => format === ours.format && metric === ours.metric)]);
        if (!theirs.some(([, row]) => row?.compares)) return null;
        const seen = (row) => (row.middle === null ? { why: sentenceOf(row.said, locale.value) } : { at: row.middle, words: `${count(row.middle)} (${t('strategy.presence.site.measure', { some: count(row.shown_on), of: count(row.of) })})` });

        return {
            key: ours.format + ours.metric, label: t(`strategy.presence.metrics.${ours.metric}`), note: `${t(`strategy.presence.formats.${ours.format}`)}. ${word('middle')}`,
            values: Object.fromEntries([['ours', seen(ours)], ...theirs.map(([one, row]) => [`p${one.place_id}`, row?.compares ? seen(row) : { why: word('tooFew') }])]),
        };
    }).filter(Boolean),
]);
</script>

<template>
  <CenterRegion :title="word('beside')" :subtitle="peers.length > 0 ? word('besideSubtitle') : null" :is-empty="() => peers.length === 0" :empty="word('noPeer')">
    <BesideLanes :parties="parties" :measures="measures" />
    <ul class="read">
      <li v-for="one in peers" :key="one.place_id">
        <WebLink :address="one.address" :label="inLocale(one, 'name', locale)" />
        <span>{{ one.read_at ? t('strategy.parts.fresh.asOf', { day: dayOf(one.read_at, locale) }) : sentenceOf(one.why_not_read, locale) }}</span>
      </li>
    </ul>
  </CenterRegion>
</template>

<style scoped>
.read { display: grid; gap: var(--space-1); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.read li { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
