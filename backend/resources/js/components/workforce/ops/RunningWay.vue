<script setup>
/*
 * The way of the work through the server, station by station: the clock that looks, what is due, what waits for a place, what goes on, what has ended. The line is
 * broken where nothing gets through now. A place is a ring and one that is taken is filled.
 */
import { computed } from 'vue';
import SinceWhen from '../shared/SinceWhen.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { soLong } from '../../../lib/workforce/health.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `GET health` or `GET /center/running` */
    now: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.health.${key}`, words);
const count = (value) => formatNumber(value, { locale: locale.value });
const when = (at) => formatDateTime(at, locale.value);
/** More places than these are a number alone. */
const MOST = 12;
const stops = computed(() => {
    const { runs, schedules, looks, queue } = props.now;
    const late = looks.some((one) => one.late);
    const last = looks.map((one) => one.last).filter(Boolean).sort()[0] ?? null;
    const stuck = runs.without_a_worker > 0 || Boolean(queue?.why) || (props.now.alarms ?? []).some(({ key }) => key === 'waits');

    return [
        { key: 'clock', icon: late ? 'alert' : 'check', name: word('clockShort'), hue: late ? 'coral' : 'teal', isBroken: late, notes: looks.map((one) => `${word(`look.${one.command}`)}: ${one.last ? when(one.last) : word('neverLooked')}`), said: last ? null : word('neverLooked') },
        { key: 'due', value: schedules.due_and_waiting, name: word('due'), hue: schedules.due_and_waiting > 0 ? 'amber' : null, notes: [`${word('on')}: ${count(schedules.on)}`, schedules.missed > 0 ? `${word('missedShort')}: ${count(schedules.missed)}` : null] },
        { key: 'waiting', value: runs.waiting, name: word('waiting'), hue: runs.waiting > 0 ? (stuck ? 'coral' : 'sky') : null, isBroken: stuck, notes: [runs.waiting_since ? word('waitingSince', { when: when(runs.waiting_since) }) : null, queue ? `${word('jobs')}: ${queue.jobs === null ? word('notKnown') : count(queue.jobs)}` : null] },
        { key: 'going', value: runs.going_on, name: word('going'), hue: runs.going_on > 0 ? 'lime' : null, places: runs.places <= MOST ? runs.places : 0, notes: [runs.gives_way_to ? word('givesWay') : tn('workforce.ops.health.places', runs.places)] },
        { key: 'ended', value: runs.ended, name: word('ended'), hue: runs.ended > 0 ? 'teal' : null, notes: [runs.failed > 0 ? `${word('failed')}: ${count(runs.failed)}` : null, runs.seconds_half === null ? word('nothingEnded') : `${word('half')} ${soLong(runs.seconds_half, tn)}`] },
    ].map((one) => ({ ...one, notes: one.notes.filter(Boolean) }));
});
</script>

<template>
  <Tile rank="lead" class="way" :title="word('way')" :grips="grips">
    <ol>
      <li v-for="one in stops" :key="one.key" :class="[one.hue ? `hue-${one.hue}` : 'is-none', { 'is-broken': one.isBroken }]" :style="one.hue ? { '--on-hue': `var(--${one.hue}-on)` } : null">
        <span class="way__disc"><UiIcon v-if="one.icon" :name="one.icon" :size="34" /><b v-else class="num">{{ count(one.value) }}</b></span>
        <div class="way__says">
          <p class="way__name">{{ one.name }}</p>
          <p v-for="note in one.notes" :key="note">{{ isolateFigures(note) }}</p>
          <p v-if="one.places" class="way__places" aria-hidden="true"><i v-for="n in one.places" :key="n" :class="{ 'is-taken': n <= one.value }" /></p>
        </div>
      </li>
    </ol>
    <p class="way__since"><SinceWhen :as-of="now.as_of" /></p>
  </Tile>
</template>

<style scoped>
.way { container: way / inline-size; }
.way p { margin: 0; }
.way__since { font-size: var(--type-1); color: var(--text-3); }
.way ol { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); margin: auto 0; padding: var(--space-5) 0; list-style: none; }
.way li { position: relative; display: grid; align-content: start; justify-items: start; gap: var(--space-4); padding-inline-end: var(--space-3); }
.way li:not(:last-child)::before { content: ''; position: absolute; inset-block-start: 45px; inset-inline: 92px 0; block-size: 6px; border-radius: var(--corner-pill); background: var(--text-3); opacity: 0.5; }
.way li.is-broken::before { opacity: 1; background: repeating-linear-gradient(90deg, var(--hue) 0 6px, transparent 6px 14px); }
.way__disc { position: relative; display: grid; place-items: center; min-inline-size: 96px; block-size: 96px; padding-inline: var(--space-3); border-radius: var(--corner-pill); background: var(--hue); color: var(--on-hue); }
.is-none .way__disc { background: var(--up); color: var(--text-3); }
.way__disc b { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.way__says { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.way__name { font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
.way__places { display: flex; flex-wrap: wrap; gap: var(--space-1); padding-block-start: var(--space-1); }
.way__places i { inline-size: 14px; block-size: 14px; border: 2px solid var(--text-3); border-radius: var(--corner-pill); }
.way__places .is-taken { border-color: var(--lime-hue); background: var(--lime-hue); }
@container way (max-width: 619px) {
    .way ol { grid-template-columns: minmax(0, 1fr); padding-block-start: 0; }
    .way li { grid-template-columns: auto minmax(0, 1fr); padding: 0 0 var(--space-5); }
    .way__says { padding-block-start: var(--space-2); }
    .way li:last-child { padding: 0; }
    .way__disc { min-inline-size: 64px; block-size: 64px; }
    .way__disc b { font-size: var(--type-5); }
    .way li:not(:last-child)::before { inset-block: 64px 0; inset-inline: 29px auto; inline-size: 6px; block-size: auto; }
    .way li.is-broken::before { background: repeating-linear-gradient(180deg, var(--hue) 0 6px, transparent 6px 14px); }
}
</style>
