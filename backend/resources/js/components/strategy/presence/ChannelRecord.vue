<script setup>
/* One channel of ours: how often it publishes, which reactions are shown, competitors on the same network, our own statistics, and what people write in sum. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChannelBeside from './ChannelBeside.vue';
import ChannelPosts from './ChannelPosts.vue';
import ChannelStatistics from './ChannelStatistics.vue';
import ChannelVoices from './ChannelVoices.vue';
import FactList from '../../legal/FactList.vue';
import Gripping from '../../layout/Gripping.vue';
import LookNow from './LookNow.vue';
import OpenedRecord from '../know/OpenedRecord.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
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
        { key: 'weeks', label: word('weeks'), value: word('weeksOf', { some: count(rhythm.weeks_with_a_post), of: count(rhythm.weeks) }), sentence: true },
        { key: 'topics', label: word('topics'), value: list(rhythm.topics, (key) => t(`strategy.presence.topics.${key}`)), sentence: true },
        { key: 'formats', label: word('formats'), value: list(rhythm.formats, (key) => t(`strategy.presence.formats.${key}`)), sentence: true },
        { key: 'shown', label: word('shown'), value: formatList(calledOf(Object.keys(rhythm.offers ?? {}), channel.data.value.meta?.called, locale.value), locale.value) || null, sentence: true },
    ];
});
/** The seven days of a week with the posts of each. */
const week = computed(() => {
    const counts = one.value.rhythm.weekdays ?? {};
    const most = Math.max(1, ...Object.values(counts));

    return [1, 2, 3, 4, 5, 6, 7].map((day) => ({ day, name: weekdayName(day, locale.value, 'short'), inFull: weekdayName(day, locale.value), n: counts[day] ?? 0, tall: `${((counts[day] ?? 0) / most) * 100}%` }));
});
const reactions = computed(() => one.value.reactions.map((row) => ({ ...row, id: row.format + row.metric, says: isolateFigures(sentenceOf(row.said, locale.value)) })));
/** What there is nothing of is one line, and no piece of its own. */
const nothing = computed(() => [one.value.beside_peers.length === 0 ? word('noPeer') : null, one.value.feedback.length === 0 ? word('noVoices') : null].filter(Boolean).join(' '));
</script>

<template>
  <OpenedRecord :resource="channel" :back="word('back')" @back="emit('back')">
    <section class="head">
      <div><h2><bdi>{{ inLocale(one, 'name', locale) ?? one.host }}</bdi></h2><p>{{ labelOf(one.kind, locale) }}. {{ t(`strategy.presence.looks.${look.key}`) }}. <WebLink :address="one.address" /></p></div>
      <LookNow v-if="one.rhythm === null" :place="one.id" />
    </section>
    <Tile v-if="one.rhythm === null" rank="lead" :title="word('rhythm')" :wide="12">
      <div class="unread"><span aria-hidden="true" /><p>{{ word('noPosts') }}</p><SaidLines :said="one.why_not_read" /></div>
    </Tile>
    <Gripping v-else form="step" :rows="[196, 170]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="word('rhythm')" :wide="12" :grips="grips">
          <div class="rhythm">
            <p class="rhythm__lead"><b class="num">{{ one.rhythm.a_week }}</b><span>{{ word('inTheMiddle') }}</span></p>
            <ol class="week" :aria-label="word('weekdays')"><li v-for="day in week" :key="day.day" :class="{ 'is-bare': day.n === 0 }"><span class="week__room"><i :style="{ blockSize: day.tall }" /></span><b class="num">{{ count(day.n) }}</b><span :title="day.inFull">{{ day.name }}</span></li></ol>
          </div>
          <!-- What was published is known up to the last look that came through: where the one after it did not, why not stands with it. -->
          <template #foot><SaidLines :said="one.rhythm.said" /><SaidLines :said="one.why_not_read" /></template>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile rank="signal" :title="word('lastPost')" :wide="12" :grips="grips"><p class="last"><b>{{ isolateFigures(dayOf(one.rhythm.last_on, locale) ?? t('strategy.presence.notKnown')) }}</b><span>{{ isolateFigures(`${word('pause')}: ${tn('strategy.presence.channels.pauseDays', one.rhythm.longest_pause_days)}`) }}</span></p><template #foot><LookNow :place="one.id" main /></template></Tile>
      </template>
      <Tile :title="word('about')" :wide="12"><FactList :facts="facts" /></Tile>
    </Gripping>

    <CenterRegion v-if="one.rhythm" :title="word('reactions')" :subtitle="word('reactionsSubtitle')" :is-empty="() => reactions.length === 0" :empty="word('noReactions')">
      <ul class="reactions">
        <li v-for="row in reactions" :key="row.id" :class="{ 'is-hidden': row.middle === null }">
          <span>{{ t(`strategy.presence.metrics.${row.metric}`) }}<small>{{ t(`strategy.presence.formats.${row.format}`) }}</small></span>
          <b>{{ row.middle === null ? t('strategy.presence.notKnown') : isolateFigures(count(row.middle)) }}</b>
          <span class="reactions__of" aria-hidden="true"><i v-for="n in Math.min(row.of, 20)" :key="n" :class="{ 'is-shown': n <= (row.shown_on / Math.max(1, row.of)) * Math.min(row.of, 20) }" /></span>
          <small>{{ row.says }}</small><small v-if="row.read_on">{{ isolateFigures(`${word('readOn')}: ${dayOf(row.read_on, locale)}`) }}</small>
        </li>
      </ul>
    </CenterRegion>

    <ChannelBeside v-if="one.beside_peers.length > 0" :channel="one" />
    <ChannelStatistics :channel="one" @brought="channel.load()" />
    <ChannelVoices v-if="one.feedback.length > 0" :feedback="one.feedback" />
    <p v-if="nothing" class="nothing">{{ nothing }}</p>
    <ChannelPosts :channel="one" />
  </OpenedRecord>
</template>

<style scoped>
.head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); }
.head h2 { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.head p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.unread { display: grid; gap: var(--space-3); }
.unread > span { block-size: 72px; border-radius: var(--corner-small); background: repeating-linear-gradient(135deg, var(--coral-hue) 0 2px, transparent 2px 10px); opacity: 0.75; }
.unread p { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.rhythm { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: end; gap: var(--space-5) var(--space-6); margin-block: auto; }
.rhythm__lead { display: grid; margin: 0; font-size: var(--type-1); color: var(--text-2); }
.rhythm__lead b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.week { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-0); text-align: center; color: var(--text-3); }
.week li { display: grid; gap: var(--space-1); min-width: 0; }
.week li > span:last-child { overflow: hidden; text-overflow: ellipsis; }
.week b { font-size: var(--type-1); font-weight: var(--weight-figure); color: var(--text); }
.week .is-bare b { color: var(--text-3); }
.week__room { display: flex; align-items: flex-end; block-size: 130px; border-radius: var(--corner-small); background: var(--ring-rest); overflow: hidden; }
.week__room i { inline-size: 100%; border-radius: var(--corner-small); background: linear-gradient(var(--teal-lit), var(--teal-deep)); }
.last { display: grid; gap: var(--space-1); margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.last b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.reactions { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.reactions li { display: grid; align-content: start; gap: var(--space-1); min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.reactions b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.reactions .is-hidden b { font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text-3); }
.reactions small { font-size: var(--type-0); color: var(--text-3); }
.reactions span small { margin-inline-start: var(--space-2); }
.reactions__of { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.reactions__of i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 2px var(--rest-lit); }
.reactions__of .is-shown { background: var(--sky-hue); box-shadow: none; }
@media (max-width: 560px) { .rhythm { grid-template-columns: minmax(0, 1fr); } .week__room { block-size: 84px; } .week li > span:last-child { font-size: var(--type-0); } }
.nothing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
