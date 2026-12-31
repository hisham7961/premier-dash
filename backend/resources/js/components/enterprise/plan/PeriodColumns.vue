<script setup>
/*
 * The periods of a budget beside each other, from left to right in both languages: a column for what happened or is seen to come, and across
 * it the line of what was planned. Before anything is measured by it the column is the plan itself, hatched, and the line what holds until then.
 * One that nobody can tell is a low grey hatching: it has no height of its own.
 * The period that is pointed at, or this one, is read over them.
 */
import { computed, ref } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { useWidth } from '../../charts/width.js';

const props = defineProps({
    /** `[{ key, name, whole, value, look: 'full' | 'open' | 'unknown', text, line, lineText }]`: `value` and `line` are numbers, null where nobody knows. */
    periods: { type: Array, required: true },
    /** What is drawn, by its look, and what the line is: `{ full, open, unknown, line }`. Only what is there is named. */
    names: { type: Object, required: true },
    label: { type: String, required: true },
    hue: { type: String, default: 'violet' },
    height: { type: Number, default: 200 },
    /** Which one is read when nobody points at one. */
    now: { type: String, default: null },
});
const host = ref(null);
const width = useWidth(host, 700);
const near = ref(null);
const read = computed(() => props.periods.find(({ key }) => key === (near.value ?? props.now)) ?? props.periods[0] ?? null);
const most = computed(() => Math.max(0, ...props.periods.flatMap(({ value, line }) => [value ?? 0, line ?? 0])) || 1);
const share = (value) => (value === null ? null : Math.max(value > 0 ? 1 : 0, (Math.max(0, value) / most.value) * 100));
/** The least room a name needs. Where there is less, every second or third is written. */
const LEAST = 52;
const every = computed(() => Math.max(1, Math.ceil(LEAST / (width.value / Math.max(1, props.periods.length)))));
const saysOf = (one) => [`${props.names[one.look] ?? ''}: ${one.text}`, one.lineText === null ? null : `${props.names.line}: ${one.lineText}`].filter(Boolean);
const key = computed(() => ['full', 'open', 'unknown'].filter((look) => props.names[look] && props.periods.some((one) => (one.value === null ? 'unknown' : one.look) === look)).map((look) => ({ look, name: props.names[look] })));
const hasLine = computed(() => props.periods.some(({ line }) => line !== null));
</script>

<template>
  <div class="periods" role="group" :aria-label="label">
    <p v-if="read" class="periods__read"><strong>{{ read.whole }}</strong><span v-for="line in saysOf(read)" :key="line">{{ line }}</span></p>
    <ul ref="host" dir="ltr" :style="{ blockSize: `${height}px` }">
      <li v-for="one in periods" :key="one.key">
        <button type="button" :aria-label="[one.whole, ...saysOf(one)].join('. ')" :aria-pressed="read?.key === one.key" @pointerenter="near = one.key" @pointerleave="near = null" @focus="near = one.key" @blur="near = null" @click="near = one.key">
          <span v-if="one.value === null || share(one.value) > 0" class="periods__column" :style="{ blockSize: one.value === null ? '14px' : `${share(one.value)}%` }"><Stretch :look="one.value === null ? 'unknown' : one.look" :hue="hue" :round="one.value === null ? 4 : 8" /></span>
          <i v-if="one.line !== null" class="periods__line" :style="{ insetBlockEnd: `${share(one.line)}%` }" />
        </button>
      </li>
    </ul>
    <ol dir="ltr" aria-hidden="true"><li v-for="(one, n) in periods" :key="one.key" :class="{ 'is-read': read?.key === one.key }"><bdi v-if="n % every === 0">{{ one.name }}</bdi></li></ol>
    <p class="periods__key"><span v-for="one in key" :key="one.look"><i><Stretch :look="one.look" :hue="hue" :round="3" /></i>{{ one.name }}</span><span v-if="hasLine"><i class="is-line" />{{ names.line }}</span></p>
  </div>
</template>

<style scoped>
.periods { display: grid; gap: var(--space-3); }
.periods :is(p, ul, ol) { margin: 0; padding: 0; list-style: none; }
.periods__read { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); min-block-size: 20px; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.periods__read strong { font-weight: var(--weight-name); color: var(--text); }
.periods ul, .periods ol { display: flex; gap: var(--space-1); }
.periods li { flex: 1 1 0; min-inline-size: 0; }
.periods button { position: relative; display: flex; align-items: end; justify-content: center; inline-size: 100%; block-size: 100%; padding: 0; background: none; border: 0; border-block-end: 1px solid var(--border); cursor: pointer; }
.periods__column { display: block; inline-size: 100%; max-inline-size: 96px; }
.periods__column > * { block-size: 100%; }
.periods__line { position: absolute; inset-inline: 0; block-size: 3px; max-inline-size: 104px; margin-inline: auto; border-radius: var(--corner-mark); background: var(--text); }
.periods button[aria-pressed='true'] { background: linear-gradient(to top, var(--up), transparent); }
.periods ol { font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); }
.periods ol li { display: flex; justify-content: center; white-space: nowrap; }
.periods ol .is-read { color: var(--text); font-weight: var(--weight-name); }
.periods__key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); font-size: var(--type-1); color: var(--text-2); }
.periods__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.periods__key i { display: block; inline-size: 18px; block-size: 12px; }
.periods__key i > * { block-size: 100%; }
.periods__key .is-line { block-size: 3px; border-radius: var(--corner-mark); background: var(--text); }
</style>
