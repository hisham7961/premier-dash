<script setup>
/*
 * How one total became another, step by step, in the reading direction; where the steps are years or months
 * (`time`), from left to right in both languages. Where the first part is so large that the steps
 * behind it would be slivers, the rest stands under a glass, and the glass says how many times it enlarges.
 *
 * On a narrow screen the same steps stand under one another. A step with no figure is hatched and has no size. Where the
 * steps do not come to the total the server stated, both are there: the total, and a line at what they come to.
 *
 *     <Waterfall :steps="[{ key: 'revenue', name: 'Revenue', value: '1744916.709' }, { key: 'cost', name: 'Cost', value: '935303.300', sign: -1 }]" currency="KWD" />
 */
import { computed, nextTick, ref, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { isolateFigures } from '../figureText.js';
import { toneOf } from './looks.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, percent, stretch } from './scale.js';
import { partsOf } from './steps.js';
import { reconciles, walk } from '../../lib/waterfall.js';
import { useWidth } from './width.js';
import { formatDecimal } from '../../lib/money.js';
import { isolate } from '../figureText.js';
import { goesFrom } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /**
     * `[{ key, name, value, sign?, short?, note?, colour?, to? }]` in their order. `sign` is 1 or -1 for a step and 0 or nothing for a
     * total, which stands on nought. The value has no sign of its own.
     */
    steps: { type: Array, required: true },
    height: { type: Number, default: 320 },
    /** The second half may stand under a glass. */
    glass: { type: Boolean, default: true },
    /** The steps are times, which run from left to right in both languages. */
    time: Boolean,
});
const at = defineModel('at', { type: String, default: null });

const say = useSay(props);
const { t, locale } = say;
const { opens, open } = useOpening();
const host = ref(null);
const width = useWidth(host, 900);
/** `walk` gives every step a `to` of its own, where its bar ends; the address of its records goes beside it. */
const walked = computed(() => walk(props.steps).map((step, index) => ({ ...step, link: props.steps[index].to ?? null })));
const drift = computed(() => reconciles(walked.value));
const parts = computed(() => partsOf(walked.value, { glass: props.glass }));
const isNarrow = computed(() => width.value < Math.max(520, props.steps.length * 64));
const last = computed(() => walked.value.findLast((step) => !step.sign && step.span !== null)?.key ?? null);
const chosen = computed(() => at.value ?? last.value);

const sideOf = (step) => (step.span === null ? 'unknown' : !step.sign ? (step.to < 0 ? 'loss' : 'total') : step.sign > 0 ? 'up' : 'fall');
/** The amount with the sign of its direction, so that colour is never the only one to say it. */
const signed = (step) => (step.value === null || step.value === undefined ? step.value : step.sign ? `${step.sign > 0 ? '+' : '-'}${String(step.value).replace(/^[-−+]/, '')}` : step.value);
const full = (step) => { const value = signed(step); return String(value ?? '').startsWith('+') ? say.full(String(value).slice(1)).replace(/(?=[\d٠-٩])/, '+') : say.full(value); };
const short = (step) => { const value = signed(step); return String(value ?? '').startsWith('+') ? say.short(String(value).slice(1)).replace(/(?=[\d٠-٩])/, '+') : say.short(value); };
/** A step says what it moved, and where that left the running figure. */
const spelled = (step) => (step.sign && step.to !== null ? `${full(step)} = ${say.full(Number(step.to.toFixed(props.decimals)))}` : full(step));
const placed = computed(() => parts.value.runs.map(({ steps, scale }) => ({
    scale,
    steps: steps.map((step, index) => ({ ...step, tone: sideOf(step), mark: step.span === null ? null : stretch(step.from, step.to, scale, 3 / props.height), end: step.to === null ? null : down(step.to, scale), isLast: index === steps.length - 1 })),
})));
const many = computed(() => isolate(formatDecimal(String(parts.value.times ?? 1), { decimals: 1, locale: locale.value })));
/** The glass: from the height the total has on the left to the height it has on the right. */
const lens = computed(() => {
    const [first, second] = placed.value;
    if (!second) return null;
    const [a, b] = [first.steps.at(-1), second.steps[0]];

    return `polygon(0% ${percent(a.mark.at)}, 100% ${percent(b.mark.at)}, 100% ${percent(b.mark.at + b.mark.length)}, 0% ${percent(a.mark.at + a.mark.length)})`;
});
const said = computed(() => [...(drift.value.agrees ? [] : [t('chart.kit.walked', { amount: say.full(Number(drift.value.walked.toFixed(props.decimals))) })]), ...props.notes]);
const drifted = computed(() => (drift.value.agrees || !placed.value.length ? null : down(drift.value.walked, placed.value.at(-1).scale)));
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), t('chart.kit.amount')], rows: props.steps.map((step) => ({ key: step.key, cells: [step.name, full(step)] })) });
function press(step) { if (!open(step.link)) at.value = step.key; }

watch(() => placed.value.map(({ steps }) => steps.map(({ key, mark }) => ({ key, mark }))), (now, was) => {
    if (now.length !== was.length || isNarrow.value) return;
    nextTick(() => host.value?.querySelectorAll('[data-bar]').forEach((el) => {
        const [run, key] = [Number(el.dataset.run), el.dataset.bar];
        const [before, after] = [was[run]?.find((one) => String(one.key) === key)?.mark, now[run]?.find((one) => String(one.key) === key)?.mark];
        goesFrom(el, before, after);
    }));
});
/** For the narrow shape: the same marks lying down, counted from where reading begins. */
const across = (step, scale) => ({ insetInlineStart: percent(1 - down(Math.max(step.from, step.to), scale) - Math.abs(step.span) / scale.span), inlineSize: step.span ? `max(3px, ${percent(Math.abs(step.span) / scale.span)})` : 0 });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :notes="said" :table="table" :height="height" :state="state === 'ready' && steps.length === 0 ? 'empty' : state">
    <div ref="host" class="fall">
      <div v-if="!isNarrow" class="fall__wide" :dir="time ? 'ltr' : undefined" :style="{ blockSize: `${height}px` }" role="group" :aria-label="label || title || ''">
        <template v-for="(run, part) in placed" :key="part">
          <div v-if="part === 1" class="fall__glass" :title="t('chart.kit.enlarged', { n: many })" aria-hidden="true"><i :style="{ '--lens': lens, clipPath: lens }" /><span>×{{ many }}</span></div>
          <ol class="fall__run" :style="{ '--steps': run.steps.length, flexGrow: run.steps.length }">
            <li v-for="(step, index) in run.steps" :key="step.key" :style="{ '--n': index * 3, ...toneOf(step.colour) }" :class="[`is-${step.tone}`, { 'is-at': step.key === chosen }]">
              <component :is="opens(step.link) || step.mark ? 'button' : 'span'" :type="opens(step.link) || step.mark ? 'button' : undefined" class="fall__step" :aria-pressed="step.mark ? step.key === chosen : undefined" :aria-label="`${step.name}: ${spelled(step)}`" :title="spelled(step)" @click="press(step)">
                <span class="fall__shaft" aria-hidden="true">
                  <i v-if="step.mark" class="fall__bar mk" :class="step.tone === 'fall' || step.tone === 'loss' ? 'mk--down' : 'mk--up'" :data-bar="step.key" :data-run="part" :style="{ insetBlockStart: percent(step.mark.at), blockSize: percent(step.mark.length) }" />
                  <i v-else class="fall__none mk is-none" />
                  <i v-if="step.end !== null && !step.isLast" class="fall__wire" :style="{ insetBlockStart: percent(step.end) }" />
                  <em :style="{ insetBlockStart: percent(step.mark?.at ?? 0.5) }">{{ step.key === chosen && width / steps.length > 118 ? full(step) : short(step) }}</em>
                </span>
                <b aria-hidden="true" :dir="time ? (locale === 'ar' ? 'rtl' : 'ltr') : undefined">{{ isolateFigures(step.short ?? step.name) }}</b>
              </component>
            </li>
            <i v-if="run.scale.low < 0" class="fall__nought" :style="{ insetBlockStart: `calc(var(--space-5) + ${(run.scale.high / run.scale.span).toFixed(4)} * (100% - var(--space-5) - 44px))` }" aria-hidden="true" />
            <i v-if="drifted !== null && part === placed.length - 1" class="fall__drift" :style="{ insetBlockStart: `calc(var(--space-5) + ${drifted.toFixed(4)} * (100% - var(--space-5) - 44px))` }" aria-hidden="true" />
          </ol>
        </template>
      </div>

      <ol v-else class="fall__ladder">
        <template v-for="(run, part) in placed" :key="part">
          <li v-if="part === 1" class="fall__lens"><span>{{ isolateFigures(t('chart.kit.enlarged', { n: many })) }}</span></li>
          <li v-for="step in part === 1 ? run.steps.slice(1) : run.steps" :key="step.key" :style="toneOf(step.colour)" :class="[`is-${step.tone}`, { 'is-at': step.key === chosen }]">
            <component :is="opens(step.link) ? 'router-link' : 'div'" :to="opens(step.link) ?? undefined">
              <span class="fall__name">{{ isolateFigures(step.name) }}</span><span class="fall__amount">{{ full(step) }}</span>
              <span class="fall__rail" aria-hidden="true"><i v-if="run.scale.low < 0" class="fall__zero" :style="{ insetInlineStart: percent(1 - run.scale.high / run.scale.span) }" /><i v-if="step.mark" class="fall__bar mk is-along mk--on" :style="across(step, run.scale)" /><i v-else class="fall__none mk is-none" /></span>
            </component>
          </li>
        </template>
      </ol>
    </div>
  </ChartFrame>
</template>

<style scoped>
.fall { min-inline-size: 0; }
.fall ol { margin: 0; padding: 0; list-style: none; }
.fall__wide { display: flex; }
.fall__run { position: relative; display: grid; grid-template-columns: repeat(var(--steps), minmax(0, 1fr)); flex: 1 1 0; min-inline-size: 0; }
.fall__run li { min-inline-size: 0; }
.fall__step { display: grid; grid-template-rows: minmax(0, 1fr) 44px; inline-size: 100%; block-size: 100%; padding: var(--space-5) 0 0; border: 0; background: none; color: inherit; font: inherit; text-align: center; cursor: default; }
button.fall__step { cursor: pointer; }
.fall__shaft { position: relative; }
.fall__bar { position: absolute; border-radius: var(--corner-small); --round: 14px; transition: filter var(--time-quick); }
.fall__wide .fall__bar, .fall__wide .fall__none { inset-inline: max(5px, calc(50% - 44px)); }
.is-total .fall__bar { border-radius: var(--corner-inner) var(--corner-inner) var(--corner-mark) var(--corner-mark); }
.is-fall { --a: var(--coral-lit); --b: var(--coral-hue); --c: var(--coral-deep); }
.is-up { --a: var(--teal-lit); --b: var(--teal-hue); --c: var(--teal-deep); }
.is-loss { --a: var(--coral-lit); --b: var(--coral-hue); --c: var(--coral-deep); }
.is-loss .fall__bar { border-radius: var(--corner-mark) var(--corner-mark) var(--corner-inner) var(--corner-inner); }
.fall__run:has(button:is(:hover, :focus-visible)) li:not(:has(button:is(:hover, :focus-visible))) .fall__bar { opacity: 0.45; }
.fall__none { position: absolute; inset-block: 0; border-radius: var(--corner-small); }
.fall__wire { position: absolute; inset-inline: calc(100% - max(5px, 50% - 44px)) calc(-1 * max(5px, 50% - 44px)); border-block-start: 1.5px dashed var(--rest-lit); }
.fall__shaft em { position: absolute; inset-inline: -8px; font-style: normal; font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-tight); color: var(--text); white-space: nowrap; transform: translateY(calc(-100% - 8px)); }
.is-unknown .fall__shaft em { inset-inline: 0; inline-size: fit-content; max-inline-size: 100%; margin-inline: auto; padding: 0 var(--space-2); border-radius: var(--corner-mark); background: var(--behind); color: var(--text-2); font-size: var(--type-0); white-space: normal; line-height: var(--leading-head); transform: translateY(-50%); }
li.is-at .fall__shaft em { font-size: var(--type-2); }
.fall__step b { padding: var(--space-2) var(--space-1) 0; font-size: var(--type-0); font-weight: 400; line-height: var(--leading-head); color: var(--text-3); display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 4; overflow-wrap: anywhere; }
.is-at .fall__step b { color: var(--text); font-weight: var(--weight-name); }
.fall__step:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; border-radius: var(--corner-inner); }
@media (hover: hover) { button.fall__step:hover b { color: var(--text); } }
.fall__glass { position: relative; flex: 0 0 clamp(36px, 6%, 72px); margin-block: var(--space-5) 44px; }
.fall__glass i { position: absolute; inset: 0; background: color-mix(in srgb, var(--b) 22%, transparent); }
:dir(rtl) > .fall__glass i { transform: scaleX(-1); }
.fall__glass span { position: absolute; inset-inline: 0; inset-block-end: 12px; text-align: center; font-size: var(--type-0); color: var(--text-2); direction: ltr; }
.fall__nought { position: absolute; inset-inline: 0; block-size: 1.5px; background: var(--rest-lit); }
.fall__drift { position: absolute; inset-inline: 0; border-block-start: 1.5px dashed var(--watch); }
/* The steps read down one edge of names and one of amounts; the room between them is what parts them, not a rule. */
.fall__ladder li > :is(a, div) { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); padding-block: var(--space-2); color: inherit; text-decoration: none; }
.fall__ladder li + li > :is(a, div) { padding-block-start: var(--space-4); }
.fall__name { min-inline-size: 0; color: var(--text-2); overflow-wrap: anywhere; }
a > .fall__name { text-decoration: underline; text-underline-offset: 4px; }
.fall__amount { font-weight: var(--weight-name); white-space: nowrap; }
.fall__rail { position: relative; grid-column: 1 / -1; block-size: 18px; }
.fall__rail .fall__bar { inset-block: 0; border-radius: var(--corner-mark); }
.fall__zero { position: absolute; inset-block: -6px; inline-size: 1.5px; background: var(--rest-lit); }
.fall__rail .fall__none { inset-inline: 0; border-radius: var(--corner-mark); }
.fall__ladder .is-at :is(.fall__name, .fall__amount) { color: var(--text); font-weight: var(--weight-name); }
.fall__lens { display: flex; align-items: center; gap: var(--space-3); padding-block: 6px; color: var(--text-3); font-size: var(--type-0); }
.fall__lens::before, .fall__lens::after { content: ''; flex: 1; border-block-start: 1px dashed var(--edge); }
</style>
