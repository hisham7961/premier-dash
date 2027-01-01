<script setup>
/*
 * How soon it hurts when each thing is gone. From the left edge, where it is gone now, the time runs outward in rings: an hour, a day, a week, a
 * month. Each thing stands on the ring of the time somebody said the company can be without it, as large as the share that goes through it, teal
 * where a plan or something to take over is on record and coral where there is neither. A share nobody told is a ring. Outward is to the right in
 * both languages, as time is.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../../charts/width.js';
import { useI18n } from '../../../i18n/index.js';
import { useSpans } from './useSpans.js';
import { away, toward } from '../../../lib/pointed.js';

const props = defineProps({
    /** `[{ key, name, minutes, share: number or null, isCovered }]`, the soonest first. */
    things: { type: Array, required: true },
    near: { type: [Number, String], default: null },
});
const emit = defineEmits(['update:near', 'choose']);
const { t } = useI18n();
const { span } = useSpans();
const host = ref(null);
const width = useWidth(host, 760);
const isSlim = computed(() => width.value < 520);
const slot = computed(() => (isSlim.value ? 60 : 40));
const height = computed(() => Math.max(240, props.things.length * slot.value + 20));
const names = computed(() => (isSlim.value ? 172 : Math.min(330, width.value * 0.4)));

const RINGS = [[60, 'hour'], [1440, 'day'], [10_080, 'week'], [43_200, 'month'], [525_600, 'year']];
const least = computed(() => Math.min(60, ...props.things.map(({ minutes }) => Math.max(1, minutes))) / 2.4);
const most = computed(() => Math.max(1440, ...props.things.map(({ minutes }) => minutes)) * 1.15);
const outOf = (minutes) => (Math.log(Math.max(minutes, least.value) / least.value) / Math.log(most.value / least.value)) * (width.value - names.value - 40) + 34;
/** The middle of all rings lies left of the edge, so that they come in as arcs. */
const back = computed(() => height.value * (isSlim.value ? 2.4 : 1.1));
const middle = computed(() => height.value / 2);
const radiusOf = (minutes) => outOf(minutes) + back.value;
const rings = computed(() => RINGS.filter(([minutes]) => minutes > least.value * 1.6 && minutes < most.value).map(([minutes, key]) => ({ key, r: radiusOf(minutes), at: outOf(minutes) })));
/** A ring is named where its name has room beside the one before it. */
const named = computed(() => rings.value.reduce((kept, one) => (kept.length === 0 || one.at - kept.at(-1).at > 62 ? [...kept, one] : kept), []));
const bodies = computed(() => props.things.map((one, at) => {
    const y = 10 + slot.value * (at + 0.5) + (height.value - 20 - props.things.length * slot.value) / 2;
    const r = radiusOf(one.minutes);

    const size = one.share === null ? 16 : 14 + Math.sqrt(one.share / 100) * (isSlim.value ? 26 : 34);

    return { ...one, y, size, x: Math.max(size / 2, Math.sqrt(Math.max(0, r * r - (y - middle.value) ** 2)) - back.value) };
}));
</script>

<template>
  <div ref="host" class="without" dir="ltr" v-on="away(() => { emit('update:near', null); })">
    <div class="without__field" :style="{ blockSize: `${height}px` }">
      <i v-for="ring in rings" :key="ring.key" class="without__ring" :style="{ inlineSize: `${ring.r * 2}px`, blockSize: `${ring.r * 2}px`, insetInlineStart: `${-back - ring.r}px`, insetBlockStart: `${middle - ring.r}px` }" aria-hidden="true" />
      <ul>
        <li v-for="one in bodies" :key="one.key" :class="[one.isCovered ? 'hue-teal' : 'hue-coral', { 'is-untold': one.share === null, 'is-far': near !== null && near !== one.key }]" :style="{ insetBlockStart: `${one.y}px`, insetInlineStart: `${one.x}px`, '--size': `${one.size}px`, '--lines': isSlim ? 2 : 1 }" v-on="toward(() => { emit('update:near', one.key); })">
          <i aria-hidden="true" />
          <button type="button" :title="one.name" :style="{ maxInlineSize: `${Math.max(names - 20, width - one.x - one.size - 14)}px` }" @click="emit('choose', one.key)"><bdi>{{ one.name }}</bdi><span><bdi>{{ span(one.minutes) }}</bdi></span></button>
        </li>
      </ul>
    </div>
    <div class="without__scale" aria-hidden="true"><span v-for="ring in named" :key="ring.key" :style="{ insetInlineStart: `${ring.at}px` }">{{ t(`enterprise.keep.rings.${ring.key}`) }}</span></div>
  </div>
</template>

<style scoped>
.without { inline-size: 100%; overflow: hidden; }
.without__field { position: relative; overflow: hidden; }
.without__ring { position: absolute; background: color-mix(in srgb, var(--text) 3%, transparent); border: 1px solid var(--border-strong); border-radius: 50%; }
ul { position: relative; block-size: 100%; margin: 0; padding: 0; list-style: none; }
li { position: absolute; display: flex; align-items: center; gap: var(--space-2); transform: translate(calc(var(--size) / -2), -50%); }
/* The marks of the others step back, and their words stay to be read. */
li.is-far { --text: var(--text-2); }
li.is-far i { opacity: .4; }
li i { flex: none; inline-size: var(--size); block-size: var(--size); background: var(--hue); border-radius: 50%; transition: opacity var(--time-quick); }
.is-untold i { background: var(--tile); border: 3px solid var(--hue); }
button { display: grid; padding: 0; font: inherit; text-align: start; color: var(--text); background: none; border: 0; cursor: pointer; }
button > bdi { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: var(--lines, 1); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); }
button span { font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); text-align: start; }
.without__scale { position: relative; block-size: 20px; margin-block-start: var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.without__scale span { position: absolute; transform: translateX(-50%); white-space: nowrap; }
</style>
