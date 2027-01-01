<script setup>
/*
 * Where the open work of an office stands, from what waits its turn to what waits for a look: a station each, one disc a piece of
 * work, and beneath a station the employees that stand there now. What is stuck stands apart from the way, and at its end what was
 * finished today. Each station leads to the list it was counted from.
 *
 *     <WorkWay :counts="counts" :figures="now.figures" />        beneath the figure of a page
 *     <WorkWay :counts="counts" :office="3" small />             one of several offices: a line of discs, and only the stations that hold work
 */
import { computed, ref } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { listOf } from '../../../lib/workforce/ops.js';
import { stationsOf } from '../../../lib/workforce/way.js';
import { useI18n } from '../../../i18n/index.js';
import { useWidth } from '../../charts/width.js';

const props = defineProps({
    /** `counts` of `GET tower` */
    counts: { type: Object, required: true },
    /** `figures` of `GET now`; none where that is not open to this reader. */
    figures: { type: Array, default: () => [] },
    office: { type: Number, default: null },
    small: Boolean,
});

const { t, locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 760);
const way = computed(() => stationsOf(props.counts, props.figures, { each: props.small ? 40 : 30 }));
/** Where nothing stands there is no station, but for the two whose nought is an answer: that nobody is at it, and that nothing was finished yet. */
const TOLD = ['work.running', 'work.done_today'];
const shown = computed(() => { const some = way.value.stations.filter(({ count, key, who }) => count > 0 || who.length > 0 || TOLD.includes(key)); return some.every(({ count }) => count === 0) ? [] : some; });
/** A station wants the room of its name; without it they stand under each other. */
const runsDown = computed(() => !props.small && width.value / shown.value.length < 88);
const called = (one) => inOneLine([inLocale(one, 'name', locale.value), t(`workforce.parts.states.figure.${one.state}`)], locale.value);
</script>

<template>
  <div ref="host" class="way" :class="{ 'way--small': small, 'way--down': runsDown }">
    <ol v-if="shown.length > 0" class="way__stations" :aria-label="t('workforce.ops.tower.way')" :style="{ '--stations': shown.length, '--high': way.high }">
      <li v-for="one in shown" :key="one.key" class="station" :class="[`hue-${one.hue}`, { 'station--none': one.count === 0, 'station--apart': one.isApart, 'station--many': one.count > 3 && one.key !== 'work.waiting' }]">
        <router-link :to="listOf(one.key, office)" class="station__way">
          <span class="station__discs" aria-hidden="true"><i v-for="n in one.discs" :key="n" /></span>
          <span class="station__words"><strong class="num">{{ formatNumber(one.count, { locale }) }}</strong>{{ ' ' }}<span>{{ t(`workforce.ops.tower.station.${one.key}`) }}</span></span>
        </router-link>
        <ul v-if="one.who.length > 0" class="station__faces" :aria-label="t('workforce.ops.tower.standing')">
          <li v-for="who in one.who" :key="who.id"><OpenableLink :to="who.to" class="station__one" :title="called(who)"><WhoFace :who="who" :size="32" /><span class="sr-only">{{ called(who) }}</span></OpenableLink></li>
        </ul>
      </li>
    </ol>
    <p v-else-if="!small" class="way__none">{{ t('workforce.ops.tower.nothingDone') }}</p>
    <p v-if="way.each > 1" class="way__each">{{ t('look.dot', { n: way.each }) }}</p>
    <dl v-if="!small && way.idle.length > 0" class="idle">
      <div v-for="{ state, who } in way.idle" :key="state">
        <dt><StateMark :state="state" />{{ ' ' }}<span class="num">{{ formatNumber(who.length, { locale }) }}</span></dt>
        <dd><ul class="station__faces"><li v-for="one in who" :key="one.id"><OpenableLink :to="one.to" class="station__one" :title="called(one)"><WhoFace :who="one" :size="32" /><span class="sr-only">{{ called(one) }}</span></OpenableLink></li></ul></dd>
      </div>
    </dl>
  </div>
</template>

<style scoped>
.way { --disc: 14px; min-width: 0; }
@container (min-width: 760px) { .way { --disc: 17px; } }
.way__stations, .station__faces { margin: 0; padding: 0; list-style: none; }
.way__stations { display: grid; grid-template-columns: repeat(var(--stations), minmax(0, 1fr)); gap: var(--space-2); }
.station { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.station__way { display: grid; gap: var(--space-2); color: var(--text); text-decoration: none; }
.station__discs { display: flex; flex-wrap: wrap-reverse; align-content: flex-start; gap: var(--space-1); max-inline-size: calc(4 * (var(--disc) + var(--space-1))); min-block-size: calc(var(--high) * (var(--disc) + var(--space-1))); }
.station__discs i { inline-size: var(--disc); block-size: var(--disc); border-radius: var(--corner-pill); background: linear-gradient(var(--hue-lit), var(--hue)); }
.station__words { display: grid; padding-block-start: var(--space-2); border-block-start: 2px solid var(--hue); font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); overflow-wrap: anywhere; }
.station__words strong { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); color: var(--text); }
.station__way:hover .station__words > span, .station__way:focus-visible .station__words > span { text-decoration: underline; text-underline-offset: 3px; }
.station--none .station__words { border-color: var(--line); }
.station--none .station__words strong { color: var(--text-3); }
.station__faces { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-2); }
.station__one { display: block; border-radius: var(--corner-small); transition: transform var(--time-quick) var(--spring); }
.station__one:hover { transform: translateY(-2px); }
.way__none { margin: 0; font-size: var(--type-2); color: var(--text-2); }
.way__each { margin: var(--space-2) 0 0; font-size: var(--type-0); color: var(--text-3); }
.idle { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: var(--space-5) 0 0; font-size: var(--type-1); color: var(--text-2); }
.idle > div { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.idle dt { display: flex; align-items: center; gap: var(--space-1); }
.idle dd { margin: 0; }

/* Under each other: the count and its name, the discs under the name, and at the end of the line whoever stands there. They are
   asked for besides, so a station where more than three can stand (with work that waits for other work nobody does) has the height of two rows of faces from the first moment. */
.way--down .way__stations { grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.way--down .station { grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); min-block-size: 44px; }
.way--down .station--many { min-block-size: 72px; }
.way--down .station__way { align-content: center; gap: var(--space-1); min-block-size: 44px; }
.way--down .station__faces { justify-content: flex-end; max-inline-size: 112px; }
.way--down .idle .station__faces { max-inline-size: none; }
.way--down .station__words { display: flex; padding: 0; border: 0; align-items: baseline; gap: var(--space-2); font-size: var(--type-1); order: -1; }
.way--down .station__words strong { flex: none; inline-size: var(--space-6); }
.way--down .station__discs { min-block-size: 0; max-inline-size: calc(9 * (var(--disc) + var(--space-1))); flex-wrap: wrap; margin-inline-start: calc(var(--space-6) + var(--space-2)); }
.way--down .station--none .station__discs { display: none; }

/* One office among others: the stations beside each other, each as wide as its work. */
.way--small { --disc: 12px; }
.way--small .way__stations { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-5); }
.way--small .station__discs { min-block-size: 0; max-inline-size: calc(10 * (var(--disc) + var(--space-1))); flex-wrap: wrap; }
.way--small .station__way { grid-template-rows: auto 1fr; min-block-size: 44px; }
.way--small .station__words { display: flex; padding: 0; border: 0; align-items: baseline; gap: var(--space-1); order: -1; }
.way--small .station__words strong { font-size: var(--type-3); }
</style>
