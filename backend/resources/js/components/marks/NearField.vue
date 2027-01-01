<script setup>
/*
 * How near each of them is to us: we stand at the foot in the middle, and whoever has more in common with us stands closer. The outer
 * band is hatched and holds those nobody has worked it out for, so that far away and not known are never taken for each other.
 *
 *     <NearField :items="[{ key, name, fit: '94.6', hue, kind, to, moved }]" :label v-model:near="near" />
 *
 * `moved` rings a mark: something that weighs a lot changed there lately. The five nearest carry their names; the others are told by
 * pointing. In a narrow place the names stand under the field.
 */
import { computed, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { pointsOf } from '../../lib/strategy/words.js';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';
import { useWidth } from '../charts/width.js';

const props = defineProps({
    items: { type: Array, required: true },
    /** What it shows, for whoever cannot see it. */
    label: { type: String, required: true },
    /** What the middle is called. */
    us: { type: String, required: true },
    /** What the outer band holds, in words. */
    unknown: { type: String, required: true },
    height: { type: Number, default: 330 },
});
const near = defineModel('near', { type: [String, Number], default: null });
const { t, locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 700);

const CORE = 66;
const BAND = 42;
const NAMED = 5;
const isNarrow = computed(() => width.value < 560);
const out = computed(() => Math.min(width.value / 2 - 2, props.height));
const zero = computed(() => out.value - BAND);
const core = computed(() => (isNarrow.value ? 44 : CORE));
const mid = computed(() => width.value / 2);
const at = (angle, far) => ({ x: mid.value + Math.cos(angle) * far, y: out.value - Math.sin(angle) * far });
const farOf = (fit) => core.value + 16 + (1 - Math.min(100, Math.max(0, Number(fit))) / 100) * (zero.value - core.value - 26);
const arch = (far) => `M${mid.value - far} ${out.value}A${far} ${far} 0 0 1 ${mid.value + far} ${out.value}Z`;
const rings = computed(() => [0, 25, 50, 75].map((fit) => ({ fit, path: arch(fit === 0 ? zero.value : farOf(fit)) })));

const known = computed(() => props.items.filter(({ fit }) => fit !== null && fit !== undefined).sort((one, other) => Number(other.fit) - Number(one.fit)));
const others = computed(() => props.items.filter(({ fit }) => fit === null || fit === undefined));
const spread = (n, of, from) => { const wide = Math.PI - 2 * from; const step = of === 1 ? wide / 2 : from === 0 ? 0 : (wide * n) / (of - 1); const angle = from + step; return locale.value === 'ar' ? angle : Math.PI - angle; };
/** Where the line from a mark meets the name it leads to: at its side or under it, and never through the words. */
const edgeOf = (label, mark) => {
    const [dx, dy] = [mark.x - label.x, mark.y - label.y];
    const part = Math.min(66 / Math.max(1, Math.abs(dx)), 30 / Math.max(1, Math.abs(dy)), 1);

    return { x: label.x + dx * part, y: label.y + dy * part };
};
const marks = computed(() => known.value.map((one, n) => {
    const angle = spread(n, known.value.length, known.value.length > 2 ? 0.42 : 0.8);
    const far = farOf(one.fit);
    const nameAt = far + 54 < zero.value ? Math.max(far + 54, core.value + 118) : far - 56;

    return { ...one, ...at(angle, far), name: one.name, words: pointsOf(one.fit, locale.value), isNamed: n < NAMED && !isNarrow.value, label: at(angle, nameAt), stem: edgeOf(at(angle, nameAt), at(angle, far)) };
}));
const dots = computed(() => others.value.map((one, n) => ({ ...one, ...at(spread(n, others.value.length, 0.09), out.value - BAND / 2) })));
const told = computed(() => [...marks.value, ...dots.value].find(({ key }) => key === near.value) ?? null);
const sayOf = (one) => [one.name, one.kind, one.fit === null || one.fit === undefined ? props.unknown : t('strategy.parts.score.of', { value: pointsOf(one.fit, locale.value) })].filter(Boolean).join(comma(locale.value));
</script>

<template>
  <div ref="host" class="nears" role="group" :aria-label="label" @pointerleave="near = null">
    <div class="nears__sky" :style="{ blockSize: `${out + 2}px` }">
      <svg class="fits" :width="width" :height="out + 2" aria-hidden="true">
        <path class="nears__band" :d="arch(out)" fill="url(#hatch-plain)" />
        <path v-for="ring in rings" :key="ring.fit" class="nears__ring" :d="ring.path" />
        <path class="nears__us" :d="arch(core)" />
        <line v-for="one in marks.filter(({ isNamed }) => isNamed)" :key="one.key" class="nears__stem" :x1="one.x" :y1="one.y" :x2="one.stem.x" :y2="one.stem.y" />
      </svg>
      <span class="nears__name" :style="{ insetBlockEnd: '12px' }">{{ us }}</span>
      <component
        :is="one.to ? RouterLink : 'span'" v-for="one in [...marks, ...dots]" :key="one.key" :to="one.to" class="nears__mark"
        :class="[`hue-${one.hue}`, { 'is-open': one.fit === null || one.fit === undefined, 'is-near': near === one.key, 'has-moved': one.moved }]"
        :style="{ left: `${one.x}px`, top: `${one.y}px` }" :aria-label="sayOf(one)" @pointerenter="near = one.key" @focus="near = one.key" @blur="near = null"
      />
      <span v-for="one in marks.filter(({ isNamed }) => isNamed)" :key="`n${one.key}`" class="nears__label" :class="{ 'is-near': near === one.key }" :style="{ left: `${one.label.x}px`, top: `${one.label.y}px` }" aria-hidden="true"><b class="num">{{ one.words }}</b><bdi>{{ one.name }}</bdi></span>
      <span v-if="told && !told.isNamed" class="nears__told" :style="{ left: `${Math.min(width - 90, Math.max(90, told.x))}px`, top: `${told.y}px`, '--under': told.y < 60 ? 1 : 0 }" :class="{ 'nears__told--under': told.y < 60 }" aria-hidden="true"><bdi>{{ told.name }}</bdi></span>
    </div>
    <ul v-if="isNarrow && marks.length > 0" class="nears__key">
      <li v-for="one in marks" :key="one.key" :class="`hue-${one.hue}`"><i aria-hidden="true" /><span><bdi>{{ one.name }}</bdi></span><b class="num">{{ one.words }}</b></li>
    </ul>
  </div>
</template>

<style scoped>
.nears { display: grid; gap: var(--space-3); }
.nears__sky { position: relative; direction: ltr; }
.nears__sky svg { position: absolute; inset: 0; overflow: visible; }
.nears__band { opacity: 0.4; }
.nears__ring { fill: var(--tile); stroke: none; }
.nears__ring { fill: color-mix(in srgb, var(--teal-hue) 11%, var(--tile)); }
.nears__ring + .nears__ring { fill: color-mix(in srgb, var(--teal-hue) 20%, var(--tile)); }
.nears__ring + .nears__ring + .nears__ring { fill: color-mix(in srgb, var(--teal-hue) 31%, var(--tile)); }
.nears__ring + .nears__ring + .nears__ring + .nears__ring { fill: color-mix(in srgb, var(--teal-hue) 44%, var(--tile)); }
.nears__us { fill: var(--teal-hue); }
.nears__stem { stroke: var(--text); stroke-width: 1.5; opacity: 0.55; }
.nears__name { position: absolute; inset-inline: 0; inline-size: fit-content; margin-inline: auto; background: var(--teal-hue); text-align: center; color: var(--teal-on); font-size: var(--type-2); font-weight: var(--weight-lead); pointer-events: none; }
.nears__mark { position: absolute; inline-size: 22px; block-size: 22px; margin: -11px 0 0 -11px; border-radius: 50%; background: var(--hue); box-shadow: 0 0 0 3px var(--tile); transition: transform var(--time-quick) var(--spring); }
.nears__mark::after { content: ''; position: absolute; inset: -9px; border-radius: 50%; }
.nears__mark.is-open { inline-size: 14px; block-size: 14px; margin: -7px 0 0 -7px; background: var(--tile); box-shadow: inset 0 0 0 2.5px var(--hue-lit); }
.nears__mark.has-moved { box-shadow: 0 0 0 3px var(--tile), 0 0 0 6px var(--now); }
.nears__mark.is-near { transform: scale(1.3); }
.nears__mark:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 6px; }
.nears__label { position: absolute; display: grid; justify-items: center; inline-size: 146px; margin-inline-start: -73px; transform: translateY(-50%); text-align: center; font-size: var(--type-1); line-height: var(--leading-head); pointer-events: none; }
.nears__label b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.nears__label bdi { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; font-weight: var(--weight-word); }
.nears__label.is-near bdi { text-decoration: underline; }
.nears__told { position: absolute; transform: translate(-50%, calc(-100% - 16px)); max-inline-size: 180px; padding: var(--space-1) var(--space-3); border-radius: var(--corner-small); background: var(--bone); color: var(--on-bone); font-size: var(--type-1); font-weight: var(--weight-word); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; pointer-events: none; }
.nears__told--under { transform: translate(-50%, 16px); }
.nears__key { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.nears__key li { display: grid; grid-template-columns: 12px minmax(0, 1fr) auto; align-items: center; gap: var(--space-2); }
.nears__key i { inline-size: 12px; block-size: 12px; border-radius: 50%; background: var(--hue); }
.nears__key b { font-weight: var(--weight-figure); }
</style>
