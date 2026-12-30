<script setup>
/*
 * What an office keeps, by who is told of it: three arches round the number in use, the whole company innermost, its departments, and what one
 * employee alone was told outermost. Each thing is a bead on the day it was seen, the oldest at the left foot and today at the right one, in both
 * languages; a ring waits for approval. Beside them the same three as presses that narrow the list.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Tile from '../../layout/Tile.vue';
import { calledOf, placeOf } from '../../../lib/workforce/memory.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ holds: { company, work, employee }, waiting: { … } }` of the server. */
    counts: { type: Object, required: true },
    /** The things themselves, those in use and those that wait, as far as they were told. */
    items: { type: Array, default: () => [] },
    today: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
/** The layer the list is narrowed to, or an empty string. */
const layer = defineModel('layer', { type: String, default: '' });
/** The thing that is pointed at, here or in the list. */
const near = defineModel('near', { type: Number, default: null });

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.memory.layers.${key}`);
const number = (n) => formatNumber(n, { locale: locale.value });
const [WIDE, MIDDLE, FOOT] = [640, 320, 292];
const LAYERS = [{ key: 'company', hue: 'sky', radius: 136 }, { key: 'work', hue: 'teal', radius: 204 }, { key: 'employee', hue: 'orchid', radius: 272 }];
const total = computed(() => LAYERS.reduce((sum, { key }) => sum + props.counts.holds[key], 0));
const layers = computed(() => LAYERS.map((one) => ({ ...one, holds: props.counts.holds[one.key], waiting: props.counts.waiting[one.key] })));
const days = computed(() => props.items.map((one) => one.observed_on).filter(Boolean).sort());
const last = computed(() => [props.today, days.value.at(-1)].filter(Boolean).sort().at(-1) ?? null);

/** Each bead on its day, moved no further than keeps it apart from the next one; more than its arch has room for are left to the figure beside it. */
const beads = computed(() => {
    const [from, to] = [Date.parse(days.value[0]), Date.parse(last.value)];

    return LAYERS.flatMap(({ key, hue, radius }) => {
        const all = props.items.filter((one) => one.layer === key && one.observed_on).sort((one, other) => one.observed_on.localeCompare(other.observed_on));
        const room = radius * Math.PI;
        const its = all.slice(-Math.floor(room / 13));
        const gap = Math.min(30, room / Math.max(1, its.length)) / room;
        const at = its.map((one) => (to > from ? (Date.parse(one.observed_on) - from) / (to - from) : 1));
        for (let i = 1; i < at.length; i += 1) at[i] = Math.max(at[i], at[i - 1] + gap);
        for (let i = at.length - 1, most = 1; i >= 0; i -= 1, most -= gap) at[i] = Math.min(at[i], most);

        return its.map((one, i) => {
            const turn = Math.PI * (1 - at[i]);
            return { one, key, hue, waits: one.state === 'proposed', x: MIDDLE + radius * Math.cos(turn), y: FOOT - radius * Math.sin(turn), r: Math.min(11, gap * room * 0.42) };
        });
    });
});
const inUse = computed(() => beads.value.filter(({ waits }) => !waits).length);
const arch = (radius) => `M ${MIDDLE - radius} ${FOOT} A ${radius} ${radius} 0 0 1 ${MIDDLE + radius} ${FOOT}`;
const told = computed(() => beads.value.find(({ one }) => one.id === near.value)?.one ?? null);
const says = (one) => inOneLine([calledOf(one, t), placeOf(one, t, locale.value), formatDate(one.observed_on, locale.value)], locale.value);
</script>

<template>
  <Tile rank="lead" class="who" :title="t('workforce.memory.list.title')" :grips="grips">
    <div class="who__in">
      <ul class="who__layers" :aria-label="word('byWho')">
        <li v-for="one in layers" :key="one.key">
          <button type="button" :aria-pressed="layer === one.key ? 'true' : 'false'" @click="layer = layer === one.key ? '' : one.key">
            <span class="who__n"><FigureText :value="one.holds" kind="count" /></span>
            <span class="who__name"><i :class="`is-${one.hue}`" aria-hidden="true" />{{ word(`names.${one.key}`) }}</span>
            <span class="who__says">{{ word(`says.${one.key}`) }}</span>
            <span v-if="one.waiting > 0" class="who__waits"><i class="is-open" aria-hidden="true" />{{ isolateFigures(tn('workforce.memory.layers.waiting', one.waiting, { n: number(one.waiting) })) }}</span>
          </button>
        </li>
      </ul>
      <figure class="who__drawn" @mouseleave="near = null">
        <div class="who__arches">
          <svg :viewBox="`0 0 ${WIDE} ${FOOT + 24}`" aria-hidden="true" :class="{ 'is-pointed': told }">
            <path v-for="one in layers" :key="one.key" class="arch" :class="[`is-${one.hue}`, { 'is-off': layer && layer !== one.key }]" :d="arch(one.radius)" />
            <g v-for="bead in beads" :key="bead.one.id" class="bead" :class="[`is-${bead.hue}`, { 'is-open': bead.waits, 'is-near': bead.one.id === near, 'is-off': layer && layer !== bead.key }]" @mouseenter="near = bead.one.id" @click="near = bead.one.id">
              <circle :cx="bead.x" :cy="bead.y" r="17" class="bead__room" /><circle :cx="bead.x" :cy="bead.y" :r="bead.r" class="bead__mark" />
            </g>
          </svg>
          <p class="who__all"><FigureText :value="total" kind="count" /><span>{{ word('inUse') }}</span></p>
        </div>
        <p v-if="days.length > 0" class="who__days" aria-hidden="true"><bdi>{{ isolateFigures(formatDate(days[0], locale)) }}</bdi><bdi>{{ last === today ? t('workforce.cost.limits.today') : formatDate(last, locale) }}</bdi></p>
        <figcaption>{{ isolateFigures(told ? says(told) : inUse < total ? t('workforce.memory.layers.drawnLast', { n: number(inUse) }) : word('drawn')) }}</figcaption>
      </figure>
    </div>
  </Tile>
</template>

<style scoped>
.who__in { display: grid; grid-template-columns: minmax(200px, 1fr) minmax(0, 1.9fr); align-items: center; gap: var(--space-4) var(--space-6); flex: 1 1 auto; }
.who__layers { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.who button { display: grid; grid-template-columns: minmax(1.4em, auto) minmax(0, 1fr); align-items: center; gap: 0 var(--space-3); inline-size: 100%; padding: var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-inner); font: inherit; text-align: start; color: var(--text); background: none; cursor: pointer; }
.who button:hover { background: var(--up); }
.who button:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; }
.who button[aria-pressed='true'] { color: var(--on-bone); background: var(--bone); }
.who__n { grid-row: 1 / span 3; align-self: start; font-size: var(--type-5); line-height: 1; font-weight: var(--weight-figure); }
.who__name, .who__waits { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.who__says, .who__waits { grid-column: 2; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.who__waits { font-weight: var(--weight-name); color: inherit; }
button[aria-pressed='true'] .who__says { color: inherit; }
.who i { flex: none; inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); background: var(--dyed); }
.who i.is-open { border: 2px solid currentcolor; background: none; }
.is-sky { --dyed: var(--sky-hue); }
.is-teal { --dyed: var(--teal-hue); }
.is-orchid { --dyed: var(--orchid-hue); }
.who__drawn { min-inline-size: 0; margin: 0; }
.who__arches { position: relative; max-inline-size: 620px; margin-inline: auto; }
svg { display: block; inline-size: 100%; overflow: visible; }
.arch { fill: none; stroke: var(--dyed); stroke-width: 44; stroke-linecap: round; opacity: 0.16; transition: opacity var(--move-touch); }
.arch.is-off { opacity: 0.06; }
.bead { cursor: pointer; transition: opacity var(--move-touch); }
.bead__room { fill: transparent; }
.bead__mark { fill: var(--dyed); }
.bead.is-open .bead__mark { fill: var(--tile); stroke: var(--text); stroke-width: 3; }
.bead.is-off, .is-pointed .bead:not(.is-near) { opacity: 0.3; }
.bead.is-near .bead__mark { stroke: var(--text); stroke-width: 3; }
.who__all { position: absolute; inset-inline: 0; inset-block-end: 5%; display: grid; justify-items: center; margin: 0 auto; inline-size: max-content; font-size: var(--type-7); line-height: 1; font-weight: var(--weight-figure); pointer-events: none; }
.who__all > :last-child { margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: 400; color: var(--text-2); }
.who__days { direction: ltr; display: flex; justify-content: space-between; max-inline-size: 620px; margin: var(--space-1) auto 0; font-size: var(--type-0); color: var(--text-2); }
figcaption { min-block-size: 3.2em; margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); text-align: center; color: var(--text-2); }
@media (max-width: 1240px) { .who__in { grid-template-columns: minmax(0, 1fr); } .who__drawn { order: -1; } }
@media (max-width: 640px) { .who__all { font-size: var(--type-6); } .who__all > :last-child { margin: 0; font-size: var(--type-0); } }
</style>
