<script setup>
/*
 * How long something held, over the days: a band for each version on one line of time, quiet where a correction took its place, hatched where it still
 * waits or is still to come until its last day. The one that is read is whole; on it a bead for each day it was told to somebody.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import StateMark from '../shared/StateMark.vue';
import { dayOn, formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { wordOf } from '../../../lib/workforce/memory.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As its own address gives it, with `history` and `use`. */
    item: { type: Object, required: true },
    hue: { type: String, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.item.${key}`, values);
const DAY = 86400000;
const today = Date.now();
const at = (value) => (value ? Date.parse(value) : null);
const day = (value) => formatDate(value, locale.value);

/** A version from the day it was seen to the day it ended or took its last day; none of them is drawn as holding beyond today. */
const versions = computed(() => (props.item.history.some(({ id }) => id === props.item.id) ? props.item.history.map((one) => (one.id === props.item.id ? props.item : one)) : [...props.item.history, props.item]));
const lives = computed(() => versions.value.map((one) => {
    const from = at(one.valid_from ?? one.observed_on ?? one.said_at);
    const ends = [at(one.ended?.at), at(one.forgotten?.at), one.valid_until && at(one.valid_until) + DAY < today ? at(one.valid_until) + DAY : null].filter(Boolean);
    const over = ends.length > 0 ? Math.min(...ends) : null;

    return { one, isThis: one.id === props.item.id, from, to: Math.max(from + DAY / 2, over ?? today), until: over === null && one.valid_until ? Math.max(today, at(one.valid_until)) : null, isOver: over !== null, wasEnded: over !== null && over === at(one.ended?.at) };
}));
const span = computed(() => {
    const from = Math.min(...lives.value.map((one) => one.from), today - DAY);

    return { from, long: Math.max(today, ...lives.value.map((one) => one.until ?? one.to)) - from };
});
const place = (moment) => Math.min(100, Math.max(0, ((moment - span.value.from) / span.value.long) * 100));
const lanes = computed(() => lives.value.map((life) => ({
    ...life, waits: life.one.state === 'proposed',
    held: { insetInlineStart: `${place(life.from)}%`, inlineSize: `${Math.max(1.5, place(life.to) - place(life.from))}%` },
    ahead: life.until && { insetInlineStart: `${place(today)}%`, inlineSize: `${place(life.until) - place(today)}%` },
})));
const told = computed(() => [...Map.groupBy(props.item.use?.last ?? [], (one) => dayOn(one.at))].map(([on, some]) => ({ on, n: some.length, at: place(at(some[0].at)) })));
const now = computed(() => place(today));
const its = computed(() => lives.value.find(({ isThis }) => isThis));
/** What is so of another version, for its band is only for the eye. */
const aboutOf = (one) => inOneLine([
    t('workforce.memory.list.seen', { day: day(one.observed_on) }), one.valid_until && t('workforce.memory.list.until', { day: day(one.valid_until) }),
    one.out_of_date && wordOf(t, 'outOfDate', one.out_of_date), one.flags?.length > 0 && !one.withheld && t('workforce.memory.flagged'), one.hold && t('workforce.memory.list.held'),
].filter(Boolean), locale.value);
/** Where its band ends, and what that day is called. */
const end = computed(() => (its.value.wasEnded ? { label: word('endedOn'), day: formatDateTime(props.item.ended.at, locale.value) } : { label: word('validUntil'), day: props.item.valid_until ? day(props.item.valid_until) : word('noEnd') }));
const edges = computed(() => ({ marginInlineStart: `${Math.min(50, place(its.value.from))}%`, marginInlineEnd: `${its.value.isOver ? Math.max(0, Math.min(100 - place(its.value.to), 50 - Math.min(50, place(its.value.from)))) : 0}%` }));
</script>

<template>
  <div class="life" :class="[`hue-${hue}`, { 'life--one': lanes.length === 1 }]">
    <ol class="life__lanes">
      <li v-for="lane in lanes" :key="lane.one.id" :class="{ 'is-this': lane.isThis, 'is-over': lane.isOver }">
        <p v-if="!lane.isThis" class="life__words"><OpenableName :to="`/workforce/memory/${lane.one.id}`"><bdi>{{ lane.one.withheld ? t(`workforce.memory.withheld.${lane.one.withheld}`) : lane.one.text }}</bdi></OpenableName></p>
        <p v-if="!lane.isThis" class="life__of"><StateMark of="knowledge" :state="lane.one.state" /><span>{{ isolateFigures(aboutOf(lane.one)) }}</span></p>
        <p v-else-if="lanes.length > 1" class="life__words">{{ word('now') }}</p>
        <div class="life__line" aria-hidden="true">
          <span :class="{ 'goes-on': !lane.isOver && !lane.waits && !lane.one.valid_until }" :style="lane.held"><Stretch :look="lane.waits ? 'open' : 'full'" :hue="lane.isThis ? hue : 'graphite'" :round="lane.isThis ? 16 : 8" /></span>
          <span v-if="lane.ahead" class="is-ahead" :style="lane.ahead"><Stretch look="open" :hue="lane.isThis ? hue : 'graphite'" :round="lane.isThis ? 16 : 8" /></span>
          <template v-if="lane.isThis"><b v-for="one in told" :key="one.on" :style="{ insetInlineStart: `${one.at}%` }">{{ one.n > 1 ? formatNumber(one.n, { locale }) : '' }}</b></template>
        </div>
        <dl v-if="lane.isThis" class="life__days">
          <div v-if="lane.until && now < 88 && now > 20" class="life__now" :style="{ insetInlineStart: `${now}%` }" aria-hidden="true">{{ t('workforce.cost.limits.today') }}</div>
          <div :style="{ marginInlineStart: edges.marginInlineStart }"><dt>{{ word(item.valid_from ? 'validFrom' : 'observed') }}</dt><dd><bdi>{{ isolateFigures(day(item.valid_from ?? item.observed_on)) }}</bdi></dd></div>
          <div :style="{ marginInlineEnd: edges.marginInlineEnd }"><dt>{{ end.label }}</dt><dd><bdi>{{ isolateFigures(end.day) }}</bdi></dd></div>
        </dl>
      </li>
    </ol>
    <p v-if="lanes.length > 1" class="life__note">{{ word('historyNote') }}</p>
  </div>
</template>

<style scoped>
.life__of { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0 0 var(--space-1); font-size: var(--type-2); line-height: var(--leading-head); color: var(--text-2); }
/* Time runs from left to right in both languages; what is written keeps the way it is read. */
.life__lanes { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.life p { margin: 0; }
.life__words { margin-block-end: var(--space-1) !important; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.is-this .life__words { font-weight: var(--weight-name); color: var(--text); }
.life__line { position: relative; direction: ltr; block-size: 16px; }
.is-this .life__line { block-size: 52px; }
.life__line > * { position: absolute; inset-block: 0; }
/* With no last day it is not cut off at today: its end is left open. */
.life__line .goes-on { mask-image: linear-gradient(to right, #000 72%, transparent); }
.life__line :deep(.stretch) { block-size: 100%; }
.life__line b { display: grid; place-items: center; inset-block: 50% auto; inline-size: 24px; block-size: 24px; translate: -50% -50%; border-radius: var(--corner-pill); font-size: var(--type-0); font-weight: var(--weight-figure); color: var(--on-bone); background: var(--bone); }
.life__line b:empty { inline-size: 12px; block-size: 12px; }
.life__days { position: relative; display: flex; justify-content: space-between; gap: var(--space-3); direction: ltr; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.life__days div:last-child { text-align: end; }
.life__days dt { color: var(--text-2); }
.life__days dd { margin: 0; font-weight: var(--weight-name); }
.life__now { position: absolute; transform: translateX(-50%); color: var(--text-2); }
.life__note { margin-block-start: var(--space-3) !important; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
/* One band alone is as high as the room a short sentence leaves it. */
.life--one { display: grid; flex: 1 1 auto; max-block-size: 208px; margin-block-start: auto; }
.life--one .life__lanes, .life--one .is-this { min-block-size: 0; }
.life--one .is-this { display: flex; flex-direction: column; }
.life--one .is-this .life__line { flex: 1 1 52px; min-block-size: 52px; }
</style>
