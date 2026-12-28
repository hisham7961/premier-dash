<script setup>
/*
 * When notices came: a stream for each day, midnight to midnight, that widens at the hour they came in, and a bead for every one of
 * them in the colour of how grave it is. What nobody has read yet is a full bead, what was read an open one. The list under it says the same in words.
 */
import { computed } from 'vue';
import { formatTime } from '../../lib/format.js';
import { NOTICE_TONES } from '../../lib/notices.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ days: { type: Array, required: true } });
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
    const wide = (x) => 1.2 + held.reduce((sum, many, h) => sum + Math.min(9, 2 + many * 1.8) * (many ? Math.exp(-(((x - h - 0.5) / 1.1) ** 2)) : 0), 0);
    const at = Array.from({ length: 97 }, (_, i) => [i * 2.5, Math.min(14, wide(i / 4))]);
    return `M${at.map(([x, w]) => `${x} ${(16 - w).toFixed(1)}`).join('L')}L${[...at].reverse().map(([x, w]) => `${x} ${(16 + w).toFixed(1)}`).join('L')}Z`;
}
/** Those of one hour stand beside one another in it. */
function beadsOf(items) {
    const held = new Map();
    for (const item of items) { const h = Math.floor(hourOf(item)); held.set(h, [...(held.get(h) ?? []), item]); }
    return [...held].map(([hour, of]) => ({ hour, held: of }));
}
const rows = computed(() => props.days.map((day) => ({ key: day.key, name: day.name, path: banks(day.items), beads: beadsOf(day.items) })));
const tones = computed(() => TONES.filter((tone) => props.days.some(({ items }) => items.some((item) => toneOf(item) === tone))));
</script>

<template>
  <div class="came">
    <div class="came__days" aria-hidden="true">
      <div v-for="day in rows" :key="day.key" class="came__day">
        <span class="came__name"><bdi>{{ day.name }}</bdi></span>
        <span class="came__way">
          <svg viewBox="0 0 240 32" preserveAspectRatio="none"><path :d="day.path" /></svg>
          <span v-for="{ hour, held } in day.beads" :key="hour" class="came__hour" :style="{ insetInlineStart: `${((hour + 0.5) / 24) * 100}%`, '--of': held.length }">
            <i v-for="item in held" :key="item.id" :class="[`came__bead--${toneOf(item)}`, { 'came__bead--read': item.read_at }]" />
          </span>
        </span>
      </div>
      <div class="came__day came__day--hours"><span /><span class="came__hours"><span v-for="h in HOURS" :key="h" class="num">{{ String(h).padStart(2, '0') }}</span></span></div>
    </div>
    <ul class="came__key">
      <li v-for="tone in tones" :key="tone"><i :class="`came__bead--${tone}`" aria-hidden="true" />{{ t(`notifications.severities.${WORDS[tone]}`) }}</li>
    </ul>
  </div>
</template>

<style scoped>
.came { display: grid; align-content: space-between; gap: var(--space-4); block-size: 100%; }
.came__days { display: grid; gap: var(--space-1); }
.came__day { display: grid; grid-template-columns: 7.5rem minmax(0, 1fr); align-items: center; gap: var(--space-3); min-block-size: 34px; }
.came__name { color: var(--text-2); font-size: var(--type-1); font-weight: var(--weight-word); }
.came__way { position: relative; block-size: 34px; }
.came__way svg { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; }
html[dir='rtl'] .came__way svg { transform: scaleX(-1); }
.came__way path { fill: color-mix(in srgb, var(--teal-hue) 34%, transparent); }
.came__hour { position: absolute; inset-block: 0; inline-size: 0; display: flex; align-items: center; justify-content: center; }
.came i { display: inline-block; flex: none; inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--bead); box-shadow: inset 0 0 0 2px var(--bead); }
.came__hour i { margin-inline: calc(-1px * min(3, var(--of) / 4)); outline: 1.5px solid var(--fill-b); }
.came .came__bead--read { background: var(--fill-b); }
.came__bead--danger { --bead: var(--coral-hue); }
.came__bead--warning { --bead: var(--amber-hue); }
.came__bead--info { --bead: var(--sky-hue); }
.came__bead--positive { --bead: var(--teal-hue); }
.came__day--hours { min-block-size: 0; }
.came__hours { display: flex; justify-content: space-between; color: var(--text-3); font-size: var(--type-0); }
.came__hours > * { inline-size: 0; display: flex; justify-content: center; }
.came__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; padding: 0; color: var(--text-2); font-size: var(--type-1); list-style: none; }
.came__key li { display: flex; align-items: center; gap: var(--space-2); }
@media (max-width: 640px) { .came__day { grid-template-columns: minmax(0, 1fr); gap: 0; } .came__day--hours > :first-child { display: none; } }
</style>
