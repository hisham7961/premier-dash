<script setup>
/*
 * When notices came: a stream for each day, midnight to midnight from left to right in both languages, that widens at the hour they came in, and on it a bead for every one
 * of them in the colour of how grave it is. Those of one hour are heaped up on that hour, so none stands on another. What nobody has
 * read yet is a full bead, what was read an open one. The list under it says the same in words.
 */
import { computed } from 'vue';
import { formatTime } from '../../lib/format.js';
import { NOTICE_TONES } from '../../lib/notices.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ days: { type: Array, required: true }, /** How many of how many are drawn, where it is not all of them. */ says: { type: String, default: null } });
const { t } = useI18n();

const TONES = ['danger', 'warning', 'info', 'positive'];
const WORDS = { danger: 'danger', warning: 'warning', info: 'info', positive: 'success' };
const HOURS = [0, 6, 12, 18, 24];
const toneOf = (item) => NOTICE_TONES[item.severity] ?? 'info';
const hourOf = (item) => { const [h, m] = formatTime(item.created_at, 'en').split(':').map((part) => Number.parseInt(part, 10)); return h + (m || 0) / 60; };

/** The banks of a stream: a swell for each hour something came in, wider the more came. */
function banks(items) {
    const held = Array(24).fill(0);
    for (const item of items) held[Math.floor(hourOf(item)) % 24] += 1;
    const wide = (x) => 0.8 + held.reduce((sum, many, h) => sum + Math.min(4, 1.2 + many * 0.6) * (many ? Math.exp(-(((x - h - 0.5) / 1.1) ** 2)) : 0), 0);
    const at = Array.from({ length: 97 }, (_, i) => [i * 2.5, Math.min(5.8, wide(i / 4))]);
    return `M${at.map(([x, w]) => `${x} ${(6 - w).toFixed(1)}`).join('L')}L${[...at].reverse().map(([x, w]) => `${x} ${(6 + w).toFixed(1)}`).join('L')}Z`;
}
/** Those of one hour, in the order they came. */
function beadsOf(items) {
    const held = new Map();
    for (const item of items) { const h = Math.floor(hourOf(item)); held.set(h, [...(held.get(h) ?? []), item]); }
    return [...held].map(([hour, of]) => ({ hour, held: of }));
}
const rows = computed(() => props.days.map((day) => ({ key: day.key, name: day.name, path: banks(day.items), beads: beadsOf([...day.items].reverse()) })));
const tones = computed(() => TONES.filter((tone) => props.days.some(({ items }) => items.some((item) => toneOf(item) === tone))));
</script>

<template>
  <div class="came">
    <div class="came__days" aria-hidden="true">
      <div v-for="day in rows" :key="day.key" class="came__day">
        <span class="came__name"><bdi>{{ day.name }}</bdi></span>
        <span class="came__way">
          <svg viewBox="0 0 240 12" preserveAspectRatio="none"><path :d="day.path" /></svg>
          <span v-for="{ hour, held } in day.beads" :key="hour" class="came__hour" :style="{ '--hour': hour + 1 }">
            <i v-for="item in held" :key="item.id" :class="[`came__bead--${toneOf(item)}`, { 'came__bead--read': item.read_at }]" />
          </span>
        </span>
      </div>
      <div class="came__day came__day--hours"><span /><span class="came__hours"><span v-for="h in HOURS" :key="h" class="num">{{ String(h).padStart(2, '0') }}</span></span></div>
    </div>
    <div class="came__foot"><ul class="came__key">
      <li v-for="tone in tones" :key="tone"><i :class="`came__bead--${tone}`" aria-hidden="true" />{{ t(`notifications.severities.${WORDS[tone]}`) }} <b class="num">{{ days.reduce((sum, { items }) => sum + items.filter((item) => toneOf(item) === tone).length, 0) }}</b></li>
    </ul><p v-if="says" class="came__says"><bdi>{{ says }}</bdi></p></div>
  </div>
</template>

<style scoped>
.came { display: grid; align-content: space-between; gap: var(--space-4); block-size: 100%; }
.came__days { display: grid; gap: var(--space-1); }
.came__day { display: grid; grid-template-columns: 7.5rem minmax(0, 1fr); align-items: end; gap: var(--space-3); min-block-size: 38px; }
.came__name { color: var(--text-2); font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-tight); }
.came__way, .came__hours { direction: ltr; }
.came__way { position: relative; display: grid; grid-template-columns: repeat(24, minmax(0, 1fr)); align-items: end; padding-block-end: var(--space-3); }
.came__way svg { position: absolute; inset-inline: 0; inset-block-end: 0; inline-size: 100%; block-size: 12px; }
.came__way path { fill: color-mix(in srgb, var(--teal-hue) 46%, transparent); }
/* Filled from the foot upward: as many beside one another as the hour is wide, and the rest on top of them. */
.came__hour { grid-row: 1; grid-column: var(--hour); display: flex; flex-wrap: wrap-reverse; justify-content: center; gap: 1px; min-inline-size: 0; }
.came i { display: inline-block; flex: none; inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--bead); box-shadow: inset 0 0 0 2px var(--bead); }
.came .came__bead--read { background: var(--fill-b); }
.came__bead--danger { --bead: var(--coral-hue); }
.came__bead--warning { --bead: var(--amber-hue); }
.came__bead--info { --bead: var(--sky-hue); }
.came__bead--positive { --bead: var(--teal-hue); }
.came__day--hours { min-block-size: 0; }
.came__hours { display: flex; justify-content: space-between; color: var(--text-3); font-size: var(--type-0); }
.came__hours > * { inline-size: 0; display: flex; justify-content: center; }
.came__foot { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-5); }
.came__says { margin: 0; color: var(--text-3); font-size: var(--type-1); }
.came__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; padding: 0; color: var(--text-2); font-size: var(--type-1); list-style: none; }
.came__key li { display: flex; align-items: center; gap: var(--space-2); }
@media (max-width: 640px) { .came__day { grid-template-columns: minmax(0, 1fr); gap: var(--space-1); } .came__day--hours > :first-child { display: none; } }
</style>
