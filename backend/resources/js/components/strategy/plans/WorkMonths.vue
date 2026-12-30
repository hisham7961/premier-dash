<script setup>
/*
 * All the work of the plans in force on the same months, a row each that is pressed to read it. What was worked on is whole up to today and what lies
 * ahead is hatched; a day that has passed goes on in dots until today. A thread runs from the end of a piece of work to the one that waits for it, and
 * the day it is due stands at its end. In a small window a row is its name and under it the whole width of the months.
 */
import { computed, useId } from 'vue';
import OpenableName from '../../OpenableName.vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import Stretch from '../../marks/Stretch.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatBucket, formatDay } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { lastsFrom, planAt } from '../../../lib/strategy/plans.js';
import { lookOf, monthsOf, threadsOf } from '../../../lib/strategy/work.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    /** Each plan with the lines of it that are shown: `{ plan, roadmap, shown }`. */
    plans: { type: Array, required: true },
    /** Said under a plan nothing of which is shown. */
    none: { type: String, required: true },
    /** The one that is read, as `plan.key`. */
    chosen: { type: String, default: null },
    /** It is read under its row (the default slot) and not beside the drawing. */
    readsUnder: Boolean,
});
const emit = defineEmits(['choose']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.work.${key}`, values);
const id = useId();
const narrow = useNarrow('row');

const HUES = { late: 'coral', held_up: 'amber', underway: 'teal', done: 'graphite', not_begun: 'graphite', dropped: 'graphite' };
/** What is under way or has not begun is seen on its bar. The rest is said. */
const SAID = ['late', 'held_up', 'done', 'dropped'];
const today = computed(() => props.plans[0].roadmap.today);
const span = computed(() => monthsOf(props.plans.flatMap(({ shown }) => shown), today.value));
const now = computed(() => span.value?.starts(today.value) ?? null);
const months = computed(() => {
    const all = span.value?.months ?? [];
    const every = Math.ceil(all.length / (narrow.value ? 3 : 8));

    // A name that would run out over the end of the months is left to the one before it.
    return all.map((one, index) => ({ ...one, label: index % every === 0 && one.from < (narrow.value ? 85 : 92) ? formatBucket(one.day, 'month', locale.value) : null }));
});
const between = (from, to) => ({ insetInlineStart: `${from}%`, inlineSize: `max(6px, ${to - from}%)` });

function barOf(one) {
    if (!one.starts_on && !one.due_on) return null;
    const { starts, ends } = span.value;
    const look = lookOf(one), state = one.step.state.value;
    const from = one.starts_on ? starts(one.starts_on) : ends(one.due_on), to = one.due_on ? ends(one.due_on) : from;
    const gone = state === 'done' ? to : ['not_begun', 'dropped'].includes(state) ? from : Math.min(to, Math.max(from, now.value));

    return {
        hue: HUES[look], whole: gone > from ? between(from, gone) : null, ahead: to > gone || gone === from ? between(gone, to) : null, dropped: state === 'dropped',
        over: one.is_late && now.value > to ? between(to, now.value) : null,
        // What is over is due no more. Beside a day that has passed stands how long it has been waiting, and the day after that.
        due: one.due_on && !['done', 'dropped'].includes(state) ? { says: formatDay(one.due_on, locale.value), place: { insetInlineStart: `${Math.max(to, now.value)}%` } } : null,
        stones: one.milestones.map((stone) => ({ key: stone.key, from: starts(stone.on), done: state === 'done' || stone.step?.state.value === 'done', late: stone.is_late })),
    };
}

const groups = computed(() => props.plans.map((plan) => {
    const threads = threadsOf(plan.shown);

    return {
        plan: plan.plan, withheld: plan.roadmap.withheld > 0, threads: threads.length,
        rows: plan.shown.map((one, index) => {
            const look = lookOf(one), key = `${plan.plan.id}.${one.key}`;
            const said = look === 'late' ? word('lateNow') : sentenceOf(one.step.state.label, locale.value);

            return {
                key, one, look, said, bar: barOf(one), isSaid: SAID.includes(look),
                who: one.person ? asWritten(one.person.name) : one.step.state.value === 'done' ? null : word('read.nobody'),
                days: lastsFrom(one.starts_on, one.due_on, (it, values) => t(`strategy.plans.${it}`, values), locale.value) ?? word('noDays'),
                // Each thread is drawn in the rows it passes: down from the end of the one, along to the beginning of the other.
                threads: threads.filter(({ from, to, before, after }) => index >= from && index <= to && before.due_on && after.starts_on).map(({ key: name, from, to, before, after }) => {
                    const [x, end] = [span.value.ends(before.due_on), span.value.starts(after.starts_on)];

                    return { key: name, part: index === from ? 'from' : index === to ? 'to' : 'by', style: { insetInlineStart: `${x}%` }, along: index === to ? between(Math.min(x, end), Math.max(x, end)) : null, isRead: [before.key, after.key].some((it) => `${plan.plan.id}.${it}` === props.chosen) };
                }),
            };
        }),
    };
}));
const how = computed(() => [word('monthsNote'), groups.value.some(({ threads }) => threads > 0) ? word('threadNote') : null].filter(Boolean).join(' '));
const pick = (key) => emit('choose', props.readsUnder && props.chosen === key ? null : key);
</script>

<template>
  <div class="months">
    <div v-if="span" class="months__scale" aria-hidden="true">
      <div class="track" dir="ltr"><span v-for="month in months" :key="month.day" :style="{ insetInlineStart: `${month.from}%` }"><bdi>{{ month.label }}</bdi></span><b :style="{ insetInlineStart: `${now}%` }">{{ word('today') }}</b></div>
    </div>
    <section v-for="group in groups" :key="group.plan.id" class="plan">
      <h3><OpenableName :to="planAt(group.plan.id, { tab: 'work' })"><bdi>{{ group.plan.name }}</bdi></OpenableName></h3>
      <p v-if="group.rows.length === 0" class="plan__none">{{ none }}</p>
      <ol v-else>
        <li v-for="row in group.rows" :key="row.key">
          <button type="button" class="work" :class="[`is-${row.look}`, { 'is-read': row.key === chosen }]" v-bind="readsUnder ? { 'aria-expanded': row.key === chosen, 'aria-controls': `${id}-${row.key}` } : { 'aria-pressed': row.key === chosen }" @click="pick(row.key)">
            <span class="work__is">
              <span class="work__name"><bdi>{{ row.one.name }}</bdi></span>
              <span class="work__who"><strong v-if="row.isSaid">{{ row.said }}</strong><span v-else class="sr-only">{{ row.said }}</span><span v-if="row.who">{{ isolateFigures(row.who) }}</span></span>
              <span class="sr-only">{{ row.days }}</span>
            </span>
            <span class="track" dir="ltr" aria-hidden="true">
              <i v-for="month in months" :key="month.day" class="track__month" :style="{ insetInlineStart: `${month.from}%` }" />
              <template v-for="thread in row.threads" :key="thread.key"><i class="thread" :class="[`thread--${thread.part}`, { 'is-read': thread.isRead }]" :style="thread.style" /><i v-if="thread.along" class="thread thread--along" :class="{ 'is-read': thread.isRead }" :style="thread.along" /></template>
              <template v-if="row.bar">
                <i v-if="row.bar.over" class="track__over" :style="row.bar.over" />
                <Stretch v-if="row.bar.ahead" class="track__bar" :class="{ 'is-dropped': row.bar.dropped }" :look="row.bar.dropped ? 'empty' : 'open'" :hue="row.bar.hue" :round="6" :style="row.bar.ahead" />
                <Stretch v-if="row.bar.whole" class="track__bar" :hue="row.bar.hue" :round="6" :style="row.bar.whole" />
                <i v-for="stone in row.bar.stones" :key="stone.key" class="track__stone" :class="{ 'is-done': stone.done, 'is-late': stone.late }" :style="{ insetInlineStart: `${stone.from}%` }" />
                <small v-if="row.bar.due" :style="row.bar.due.place"><bdi>{{ row.bar.due.says }}</bdi></small>
              </template>
              <small v-else class="track__none"><bdi>{{ row.days }}</bdi></small>
              <i v-if="now !== null" class="track__now" :style="{ insetInlineStart: `${now}%` }" />
            </span>
          </button>
          <OpensUnder v-if="readsUnder" :id="`${id}-${row.key}`" :open="row.key === chosen"><div class="months__read"><slot /></div></OpensUnder>
        </li>
      </ol>
      <p v-if="group.withheld" class="plan__none">{{ t('strategy.parts.region.withheld') }}</p>
    </section>
    <p v-if="span" class="months__how">{{ how }}</p>
  </div>
</template>

<style scoped>
.months { container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.months > * { --names: clamp(15rem, 28cqi, 24rem); }
.months p { margin: 0; }
.months__read { padding-block: var(--space-2) var(--space-4); }
.months__scale { padding-inline-start: calc(var(--names) + var(--space-4)); padding-inline-end: var(--space-3); }
.months__scale .track { block-size: 44px; font-size: var(--type-0); color: var(--text-3); }
.months__scale .track span { position: absolute; inset-block-end: 0; white-space: nowrap; }
.months__scale .track b { position: absolute; inset-block-start: 0; padding: 0 var(--space-2); translate: -50% 0; border-radius: var(--corner-pill); background: var(--text); color: var(--tile); font-weight: var(--weight-name); line-height: var(--leading-body); white-space: nowrap; }
.plan h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.plan ol { margin: 0; padding: 0; list-style: none; }
.plan .plan__none, .months .months__how { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.work { display: grid; grid-template-columns: calc(var(--names) - var(--space-3)) minmax(0, 1fr); gap: 0 var(--space-4); inline-size: calc(100% + var(--space-3)); min-height: 72px; margin-inline-start: calc(-1 * var(--space-3)); padding: 0 var(--space-3); border: 0; border-radius: var(--corner-tile); background: transparent; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.work:hover { background: var(--control); }
.work.is-read { background: var(--control); box-shadow: inset 0 0 0 1px var(--line); }
.work__is { display: grid; align-content: center; gap: var(--space-1); min-width: 0; padding-block: var(--space-2); }
.work__name { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 3; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.work__who { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.work__who strong { font-weight: var(--weight-name); color: var(--text-2); }
.is-late .work__who strong { color: var(--critical); }
.is-held_up .work__who strong { color: var(--watch); }
.is-done .work__name, .is-dropped .work__name { color: var(--text-2); }
.track { position: relative; display: block; min-width: 0; margin-inline-end: calc(var(--space-8) + var(--space-5)); }
.track > * { position: absolute; }
.track__month { inset-block: 0; border-inline-start: 1px solid var(--line); }
.track__bar { inset-block: calc(50% - 14px); block-size: 28px; }
.track__over { inset-block-start: calc(50% - 1px); border-block-start: 3px dotted var(--coral-hue); }
.track__now { inset-block: 0; border-inline-start: 2px solid var(--text); }
.track__stone { inset-block-start: calc(50% - 7px); inline-size: 14px; block-size: 14px; translate: -50% 0; rotate: 45deg; border: 2px solid var(--text); background: var(--tile); }
.track__stone.is-done { background: var(--text); }
.track__stone.is-late { border-color: var(--coral-hue); }
.track small { inset-block-start: 50%; translate: 0 -50%; padding-inline: var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); white-space: nowrap; color: var(--text-2); }
.track .track__none { inset-inline-start: 0; color: var(--text-3); }
.thread { inline-size: 0; border-inline-start: 1.5px solid var(--text-3); }
.thread--from { inset-block: 50% 0; }
.thread--by { inset-block: 0; }
.thread--to { inset-block: 0 50%; }
.thread--along { inset-block-start: 50%; block-size: 0; border-inline-start: 0; border-block-start: 1.5px solid var(--text-3); }
.thread.is-read { border-color: var(--text); }
@media (max-width: 640px) {
    .months__scale { padding-inline-start: 0; }
    .work { grid-template-columns: minmax(0, 1fr); padding-block: var(--space-1) var(--space-2); }
    .work > .track { block-size: 40px; }
    .work.is-read .work__name { -webkit-line-clamp: none; }
    .work.is-read { background: transparent; box-shadow: none; }
}
</style>
