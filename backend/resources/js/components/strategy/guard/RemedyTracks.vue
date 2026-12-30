<script setup>
/*
 * Every remedy on its own way: a row each, with the steps in the same places for all of them, whole up to where it stands. One that needs no approval
 * begins at the work; one that was refused or dropped ends in a broken line where it stopped. What the way does not show, a result or that
 * it stopped, is said at the end of the row with its next day, and the row leads to its incident.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { formatDate } from '../../../lib/format.js';
import { incidentAt, stoppedAt } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ remedies: { type: Array, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.remedies.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const STEPS = ['waiting', 'approved', 'underway', 'done', 'measured'];
const steps = computed(() => STEPS.map((key) => ({ key, label: t(`strategy.guard.work.steps.${key}`) })));

function nextOf(one) {
    const day = (value) => formatDate(value, locale.value);
    if (one.result?.measured_at) return word('measured', { day: day(one.result.measured_at) });
    if (one.done_on) return one.measure_on ? word('measureOn', { day: day(one.measure_on) }) : t('strategy.guard.work.notMeasured');
    if (['refused', 'dropped', 'offered'].includes(one.state)) return null;

    return one.due_on ? word(one.is_late ? 'lateSince' : one.hasGone ? 'dayGone' : 'due', { day: day(one.due_on) }) : word('noDay');
}
const rows = computed(() => props.remedies.map((one) => {
    const stopped = stoppedAt(one), at = STEPS.indexOf(stopped ?? one.state);

    return {
        id: one.id, to: incidentAt(one.incident_id), name: said(one.name), against: said(one.incident.title), isLate: one.is_late, hasGone: one.hasGone === true, next: nextOf(one),
        isDrawn: ['waiting', 'approved', 'underway', 'done'].includes(one.state), state: said(one.result?.outcome_said ?? one.state_said), who: one.holder?.name ?? (one.state === 'offered' ? null : t('strategy.guard.incidents.nobody')),
        dots: STEPS.map((key, index) => ({ key, look: !one.needs_approval && index < 2 ? 'none' : index > at ? 'ahead' : index < at ? 'past' : stopped ? 'stopped' : 'now' })),
    };
}));
</script>

<template>
  <div class="tracks">
    <div class="tracks__steps" aria-hidden="true"><span v-for="step in steps" :key="step.key">{{ step.label }}</span></div>
    <ol>
      <li v-for="row in rows" :key="row.id" :class="{ 'is-late': row.isLate, 'has-gone': row.hasGone }">
        <div class="is"><OpenableName class="is__name" :to="row.to">{{ isolateFigures(row.name) }}</OpenableName><p>{{ isolateFigures(row.against) }}</p></div>
        <div class="track" aria-hidden="true"><i v-for="dot in row.dots" :key="dot.key" :class="`is-${dot.look}`" /></div>
        <p class="ends"><strong :class="{ 'sr-only': row.isDrawn }">{{ row.state }}</strong><span v-if="row.next">{{ isolateFigures(row.next) }}</span><span v-if="row.who">{{ isolateFigures(row.who) }}</span></p>
      </li>
    </ol>
  </div>
</template>

<style scoped>
.tracks { container-type: inline-size; }
.tracks ol, .tracks p { margin: 0; padding: 0; list-style: none; }
.tracks li { position: relative; display: grid; gap: var(--space-2) var(--space-5); padding-block: var(--space-4); border-block-start: 1px solid var(--line); }
.tracks li:hover { background: var(--control); }
.is__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.is__name { position: static; }
.is__name::after { content: ''; position: absolute; inset: 0; }
.is p, .ends { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.is p { margin-block-start: var(--space-1); overflow-wrap: anywhere; }
.ends { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.ends strong { font-weight: var(--weight-name); color: var(--text); }
.ends span:first-of-type { color: var(--text); }
.is-late .ends span:first-of-type, .has-gone .ends span:first-of-type { font-weight: var(--weight-name); color: var(--critical); }
.track, .tracks__steps { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); }
.tracks__steps { padding-block-end: var(--space-3); font-size: var(--type-0); line-height: var(--leading-head); text-align: center; color: var(--text-3); }
.track { container-type: inline-size; align-items: center; min-height: 24px; }
.track i { --dot: var(--teal-hue); position: relative; justify-self: center; inline-size: 14px; block-size: 14px; border: 2px solid var(--dot); border-radius: var(--corner-pill); }
.is-late .track i { --dot: var(--coral-hue); }
/* A thread to the next step: whole where it was walked. */
.track i:not(:last-child)::after { content: ''; position: absolute; inset-block-start: calc(50% - 1px); inset-inline-start: calc(100% + 2px); inline-size: calc(20cqi - 18px); border-block-start: 2px solid var(--line); }
.track .is-past::after { border-color: var(--dot); }
.track .is-past, .track .is-now { background: var(--dot); }
.track .is-now { inline-size: 24px; block-size: 24px; outline: 4px solid color-mix(in srgb, var(--dot) 30%, transparent); }
.track .is-ahead, .is-late .track .is-ahead { --dot: var(--text-3); }
.track .is-stopped { --dot: var(--text-2); border-style: dashed; }
.track .is-none { visibility: hidden; }
@container (min-width: 52rem) {
    .tracks li { grid-template-columns: minmax(0, 5fr) minmax(0, 6fr) minmax(0, 3fr); align-items: center; }
    .tracks__steps { inline-size: calc((100% - 2 * var(--space-5)) * 6 / 14); margin-inline-start: calc((100% - 2 * var(--space-5)) * 5 / 14 + var(--space-5)); }
    .ends { display: grid; }
}
</style>
