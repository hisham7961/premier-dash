<script setup>
/*
 * The day that comes first, with the weight of a figure: how far off it is under it, and beside it what has to be done
 * by then.
 *
 * The slot `drawing` stands under both over the whole width: the days it is one of.
 *
 *     <DayLead :label="t('legal.case.nextDeadline')" :on="first.action_deadline" :title="…" :to="…" :lines="[…]"
 *              :facts="[{ key, label, metric, kind, to? }]" />
 *
 * Where no day comes next, `statement` says so in words, in the same place, and `lines` says what that rests on. The
 * facts are the counts that belong to it: those with no day at all, those nobody has confirmed.
 */
import DaysAway from './DaysAway.vue';
import FigureValue from '../FigureValue.vue';
import OpenableName from '../OpenableName.vue';
import Tile from '../layout/Tile.vue';
import { formatDay } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    label: { type: String, required: true },
    on: { type: String, default: null },
    /** The days left as the server counted them, where it did. */
    left: { type: Number, default: null },
    /** Words where there is no day. */
    statement: { type: String, default: null },
    /** What is due on it. */
    title: { type: String, default: null },
    to: { type: [String, Object], default: null },
    lines: { type: Array, default: () => [] },
    facts: { type: Array, default: () => [] },
    /** Of the twelve columns of a grid of tiles: fewer where what is wrong stands beside it on the signal. */
    wide: { type: Number, default: 12 },
    /** Corners given to what stands beside it (`Gripping`). */
    grips: { type: Object, default: undefined },
});

const { locale } = useI18n();
</script>

<template>
  <Tile :title="label" rank="lead" :wide="wide" :grips="grips">
    <template v-if="$slots.acts" #acts><slot name="acts" /></template>
    <div class="day" :class="{ 'day--words': !on }">
      <div class="day__when">
        <p class="day__date big" :class="{ 'day__date--words': !on }"><bdi>{{ on ? formatDay(on, locale) : statement }}</bdi></p>
        <p v-if="on" class="day__away"><DaysAway :on="on" :left="left" /></p>
      </div>
      <div class="day__what">
        <p v-if="title" class="day__title"><OpenableName :to="to">{{ isolateFigures(title) }}</OpenableName></p>
        <p v-for="line in lines.filter(Boolean)" :key="line" class="day__line"><bdi>{{ isolateFigures(line) }}</bdi></p>
        <slot />
      </div>
      <dl v-if="facts.length > 0" class="day__facts">
        <div v-for="fact in facts" :key="fact.key">
          <dt>{{ fact.label }}</dt>
          <dd><OpenableName :to="fact.to" :class="fact.tone && `day__fact--${fact.tone}`"><FigureValue :metric="fact.metric" :kind="fact.kind ?? 'count'" /></OpenableName></dd>
        </div>
      </dl>
    </div>
    <div v-if="$slots.drawing" class="day__drawing"><slot name="drawing" /></div>
  </Tile>
</template>

<style scoped>
.day { container-type: inline-size; display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-4) var(--space-7); }
.day p { margin: 0; }
/* Words alone stand low, so they keep clear of what rises into the lead (`Gripping`, `bay`). */
.day--words { padding-inline-end: var(--clear, 0px); }
.day__date { font-size: var(--type-6); }
.day__date--words { max-width: 24ch; font-size: var(--type-4); font-weight: var(--weight-name); }
[dir='rtl'] .day__date { line-height: var(--leading-head); }
.day__drawing { margin-block-start: auto; padding-block-start: var(--space-5); }
.day__away > * { font-size: var(--type-2); }
.day__what { flex: 1 1 18rem; min-width: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.day__title { color: var(--text); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.day__facts { flex: 0 1 18rem; display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-1); }
.day__facts > div { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-4); }
.day__facts dt { color: var(--text-2); }
.day__fact--danger { color: var(--critical); }
.day__fact--warning { color: var(--watch); }
.day__facts dd { margin: 0; font-weight: var(--weight-name); text-align: end; }
@media (max-width: 640px) { .day__facts { flex-basis: 100%; } .day { gap: var(--space-4); } }
</style>
