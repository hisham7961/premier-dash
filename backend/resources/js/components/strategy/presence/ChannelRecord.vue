<script setup>
/* One channel of ours: how often it publishes, which reactions are shown, competitors on the same network, our own statistics, and what people write in sum. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChannelBeside from './ChannelBeside.vue';
import ChannelPosts from './ChannelPosts.vue';
import ChannelStatistics from './ChannelStatistics.vue';
import ChannelVoices from './ChannelVoices.vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import LeadFigure from '../../LeadFigure.vue';
import LookNow from './LookNow.vue';
import OpenedRecord from '../know/OpenedRecord.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import WebLink from './WebLink.vue';
import { calledOf, countsOf, dayOf, labelOf, lookOf } from '../../../lib/strategy/presence.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';
import { weekdayName } from '../../../lib/legalCalendar.js';

const props = defineProps({ id: { type: Number, required: true } });
const emit = defineEmits(['back']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.channels.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const channel = useStrategyResource((ask) => ask(`/presence/channels/${props.id}`), { also: () => props.id });
const one = computed(() => channel.data.value?.data ?? null);
const look = computed(() => lookOf(one.value));

const list = (counts, name) => formatList(countsOf(counts, name, locale.value), locale.value) || null;
const facts = computed(() => {
    const { rhythm } = one.value;

    return [
        { key: 'posts', label: word('posts'), value: count(rhythm.posts) },
        { key: 'last', label: word('lastPost'), value: dayOf(rhythm.last_on, locale.value), sentence: true },
        { key: 'weeks', label: word('weeks'), value: word('weeksOf', { some: count(rhythm.weeks_with_a_post), of: count(rhythm.weeks) }), sentence: true },
        { key: 'pause', label: word('pause'), value: tn('strategy.presence.channels.pauseDays', rhythm.longest_pause_days), sentence: true },
        { key: 'topics', label: word('topics'), value: list(rhythm.topics, (key) => t(`strategy.presence.topics.${key}`)), sentence: true },
        { key: 'formats', label: word('formats'), value: list(rhythm.formats, (key) => t(`strategy.presence.formats.${key}`)), sentence: true },
        { key: 'weekdays', label: word('weekdays'), value: list(rhythm.weekdays, (day) => weekdayName(Number(day), locale.value)), sentence: true },
        { key: 'shown', label: word('shown'), value: formatList(calledOf(Object.keys(rhythm.offers ?? {}), channel.data.value.meta?.called, locale.value), locale.value) || null, sentence: true },
    ];
});
const columns = computed(() => [
    { key: 'reaction', label: word('reaction'), primary: true }, { key: 'middle', label: word('middle'), numeric: true }, { key: 'shown', label: word('shownOn'), prose: true }, { key: 'on', label: word('readOn') },
]);
const reactions = computed(() => one.value.reactions.map((row) => ({ ...row, id: row.format + row.metric })));
</script>

<template>
  <OpenedRecord :resource="channel" :back="word('back')" @back="emit('back')">
    <section class="head">
      <div class="head__title">
        <h2><bdi>{{ inLocale(one, 'name', locale) ?? one.host }}</bdi></h2>
        <LookNow :place="one.id" />
      </div>
      <div class="head__about">
        <span>{{ labelOf(one.kind, locale) }}</span>
        <StatusChip :tone="look.tone" :label="t(`strategy.presence.looks.${look.key}`)" />
        <WebLink :address="one.address" />
      </div>
      <SaidLines :said="one.why_not_read" />
    </section>

    <CenterRegion :title="word('rhythm')" :is-empty="() => one.rhythm === null" :empty="word('noPosts')">
      <div class="part">
        <LeadFigure :label="word('inTheMiddle')" :statement="one.rhythm.a_week" />
        <SaidLines :said="one.rhythm.said" />
        <FactList :facts="facts" />
      </div>
    </CenterRegion>

    <CenterRegion v-if="one.rhythm" :title="word('reactions')" :subtitle="word('reactionsSubtitle')" :is-empty="() => reactions.length === 0" :empty="word('noReactions')">
      <DataTable :columns="columns" :rows="reactions">
        <template #cell-reaction="{ row }">{{ t(`strategy.presence.metrics.${row.metric}`) }} <span class="more">{{ t(`strategy.presence.formats.${row.format}`) }}</span></template>
        <template #cell-middle="{ row }">{{ row.middle === null ? t('strategy.presence.notKnown') : count(row.middle) }}</template>
        <template #cell-shown="{ row }">{{ isolateFigures(sentenceOf(row.said, locale)) }}</template>
        <template #cell-on="{ row }">{{ dayOf(row.read_on, locale) ?? '—' }}</template>
      </DataTable>
    </CenterRegion>

    <ChannelBeside v-if="one.rhythm || one.beside_peers.length > 0" :channel="one" />
    <ChannelStatistics :channel="one" @brought="channel.load()" />
    <ChannelVoices :feedback="one.feedback" />
    <ChannelPosts :channel="one" />
  </OpenedRecord>
</template>

<style scoped>
.head { display: grid; gap: var(--space-2); min-width: 0; }
.head__title { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.head h2 { margin: 0; font-size: var(--type-4); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.head__about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
.part { display: grid; gap: var(--space-3); min-width: 0; }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
