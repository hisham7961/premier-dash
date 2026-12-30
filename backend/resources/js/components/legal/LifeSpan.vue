<script setup>
/*
 * The life of a paper or an agreement as one band from its first day to its last: what of it is over is solid and quiet, what is left
 * has the colour of how near the end is, and today stands on it. One that is over runs past its end in coral. A first day nobody wrote
 * down is hatched, for the band then does not begin where the paper did. What was closed before its last day (`over`) is not late: the
 * day it was closed stands on it, and the days that did not come are hatched. It runs from left to right in both languages, as time does
 * in every drawing; its words keep the direction of the page.
 *
 *     <LifeSpan from="2025-06-11" to="2027-06-11" :marks="[{ key, on, name }]" />
 */
import { computed } from 'vue';
import Stretch from '../marks/Stretch.vue';
import { daysBetween } from '../../lib/legalDuty.js';
import { today } from '../../lib/legalRisk.js';
import { formatDate } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    from: { type: String, default: null },
    to: { type: String, required: true },
    /** Days before the end from which it is near. */
    near: { type: Number, default: 90 },
    /** Days on the way that count: a notice, a renewal. */
    marks: { type: Array, default: () => [] },
    firstName: { type: String, default: null },
    lastName: { type: String, default: null },
    /** The day that stands on it, where that is not today: a page that shows an earlier one. */
    on: { type: String, default: null },
    /** The day it was closed on, before its last one or on it. */
    over: { type: String, default: null },
});

const { t, locale, direction } = useI18n();
const shown = computed(() => props.over ?? props.on ?? today());
const left = computed(() => daysBetween(shown.value, props.to));
/** Without a first day it begins a year before whichever comes first, today or its end. */
const first = computed(() => props.from ?? `${Number((props.to < shown.value ? props.to : shown.value).slice(0, 4)) - 1}${(props.to < shown.value ? props.to : shown.value).slice(4)}`);
const last = computed(() => [props.to, shown.value, ...props.marks.map(({ on }) => on)].sort().at(-1));
const whole = computed(() => Math.max(1, daysBetween(first.value, last.value)));
const at = (day) => Math.min(100, Math.max(0, (daysBetween(first.value, day) / whole.value) * 100));
const spent = computed(() => at(props.to < shown.value ? props.to : shown.value));
const hue = computed(() => (left.value <= props.near && props.on === null ? 'amber' : 'sky'));
const flags = computed(() => props.marks.filter(({ on }) => on > first.value && on < last.value).map((one) => ({ ...one, at: at(one.on) })));
</script>

<template>
  <div class="life">
    <div class="life__band" aria-hidden="true">
      <Stretch v-if="spent > 0" class="life__part" :look="from ? 'full' : 'unknown'" hue="graphite" :style="{ insetInlineStart: 0, inlineSize: `calc(${spent}% - 3px)` }" />
      <Stretch v-if="left > 0" class="life__part" :look="over ? 'unknown' : 'full'" :hue="hue" :style="{ insetInlineStart: `calc(${spent}% + 3px)`, inlineSize: `calc(${at(to) - spent}% - 3px)` }" />
      <Stretch v-if="left < 0" class="life__part" hue="coral" :style="{ insetInlineStart: `calc(${spent}% + 3px)`, inlineSize: `calc(${at(shown) - spent}% - 3px)` }" />
      <i v-for="one in flags" :key="one.key" class="life__flag" :style="{ insetInlineStart: `${one.at}%` }" />
      <i class="life__now" :style="{ insetInlineStart: `calc(${at(shown)}% - 3px)` }" />
    </div>
    <dl class="life__days">
      <div v-if="from"><dt :dir="direction">{{ firstName ?? t('legal.folder.issuedOn') }}</dt><dd :dir="direction">{{ isolateFigures(formatDate(from, locale)) }}</dd></div>
      <div v-for="one in marks" :key="one.key"><dt :dir="direction">{{ one.name }}</dt><dd :dir="direction">{{ isolateFigures(formatDate(one.on, locale)) }}</dd></div>
      <div class="life__last" :style="left < 0 ? { '--past': `${100 - spent}%` } : null"><dt :dir="direction">{{ lastName ?? t('legal.folder.endsOn') }}</dt><dd :dir="direction">{{ isolateFigures(formatDate(to, locale)) }}</dd></div>
    </dl>
  </div>
</template>

<style scoped>
.life { direction: ltr; }
.life__band { position: relative; block-size: 64px; }
.life__part { position: absolute; inset-block: 8px; block-size: 48px; }
.life__now { position: absolute; inset-block: 0; inline-size: 6px; border-radius: var(--corner-pill); background: var(--signal-ink); box-shadow: 0 0 0 3px var(--fill-b); }
.life__flag { position: absolute; inset-block: 4px; inline-size: 3px; margin-inline-start: -1px; border-radius: var(--corner-pill); background: var(--text); }
.life__days { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-2) var(--space-5); margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
/* A name stands at the edge of the band it belongs to, whichever way it is read. */
.life__days :is(dt, dd) { text-align: -webkit-match-parent; text-align: match-parent; }
.life__days dt { color: var(--text-3); }
.life__days dd { margin: 0; font-weight: var(--weight-name); }
/* The last day is named where it lies: a band that ran past it goes on beyond its name. */
.life__last { text-align: end; margin-inline: auto min(var(--past, 0%), calc(100% - 15rem)); }
</style>
