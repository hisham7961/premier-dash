<script setup>
/*
 * The field of a drawing over time or over a few named things: the axis, the names beneath, the period under the
 * finger and its figures. What is drawn in it comes through the slot; everything there stands in shares of the field.
 *
 * Time runs from left to right in both languages. Things that are no time follow the reading direction.
 */
import { computed, ref } from 'vue';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';
import { usePointer } from './pointer.js';
import { percent, slotAt, thinned } from './scale.js';
import { useWidth } from './width.js';

const props = defineProps({
    count: { type: Number, required: true },
    height: { type: Number, default: 240 },
    /** Of `reach()`. */
    scale: { type: Object, required: true },
    /** Writes a step of the axis; without it there is no axis. */
    tick: { type: Function, default: null },
    /** Under the picture, as short as they may be. */
    names: { type: Array, default: () => [] },
    /** `(index) => ({ name, note?, lines: [{ key, name?, text, look?, colour? }] })`: what the finger reads. */
    read: { type: Function, required: true },
    to: { type: Function, default: () => null },
    label: { type: String, default: '' },
    isTime: { type: Boolean, default: true },
    /** Room over the field for the figure of a column. Without it the figures float beside the finger. */
    head: { type: Number, default: 0 },
    /** `(index) => share`: how far down the figure stands, where it stands at its mark. */
    top: { type: Function, default: null },
    /** The period under the finger gets a ground of its own. */
    band: { type: Boolean, default: false },
    /** The figures stay when no finger is there. */
    stays: { type: Boolean, default: false },
    noNames: { type: Boolean, default: false },
});
const at = defineModel('at', { type: Number, default: null });

const field = ref(null);
const width = useWidth(field);
const { locale, direction } = useI18n();
const isMirrored = () => !props.isTime && field.value !== null && globalThis.getComputedStyle(field.value).direction === 'rtl';
/*
 * Which way the figure of the chosen mark moves off the edge it is pinned to.
 *
 * It follows the direction the drawing itself is laid out in, which is not always the page's: time runs from left to
 * right in both languages, so a chart of days is `ltr` inside an Arabic page. Said here and not in a rule, because a
 * rule can only ask what language the page is in, and the answer to that is the page and not the drawing.
 */
const way = computed(() => (props.isTime || direction.value !== 'rtl' ? 1 : -1));
const { at: found, near, on } = usePointer({
    count: () => props.count,
    chosen: at,
    to: (index) => props.to(index),
    mirrored: isMirrored,
    find: (event, box) => {
        if (!box.width || props.count === 0) return null;
        const share = (event.clientX - box.left) / box.width;

        return slotAt(isMirrored() ? 1 - share : share, props.count);
    },
});
const isAsked = ref(false);
const shown = computed(() => (props.stays || near.value !== null || isAsked.value ? found.value : null));
const reading = computed(() => (shown.value === null ? null : props.read(shown.value)));
const wordsOf = ({ name, note, lines }) => [name, lines[0]?.text, note].filter(Boolean).join(' ').length * 7.4 + 28;
/** On a narrow screen a figure with much beside it takes two lines, and has the room for both from the start. */
const over = computed(() => (props.head > 0 && width.value < 480 && Array.from({ length: props.count }, (_, index) => wordsOf(props.read(index))).some((wide) => wide > width.value + 40) ? props.head + 16 : props.head));
/** The figure stands over every mark it covers, and not only over its own. About as wide as its words are long. */
const rise = computed(() => {
    if (!props.top || !reading.value) return 0;
    const half = Math.min(1, wordsOf(reading.value) / Math.max(1, width.value)) / 2;
    const centre = Math.min(1 - half, Math.max(half, middle(shown.value)));
    const [first, last] = [slotAt(centre - half + 0.001, props.count), slotAt(centre + half - 0.001, props.count)];

    return Math.min(...Array.from({ length: last - first + 1 }, (_, index) => props.top(first + index)));
});
const middle = (index) => (index + 0.5) / Math.max(1, props.count);
const each = computed(() => width.value / Math.max(1, props.count));
/** A few names may take two lines in the width of their mark; many are thinned out. */
const isRoomy = computed(() => !props.isTime && each.value >= 44);
const written = computed(() => (isRoomy.value ? new Set(props.names.keys()) : thinned(props.names, width.value)));
const spoken = computed(() => {
    if (found.value === null) return undefined;
    const { name, note, lines } = props.read(found.value);

    return [name, note, ...lines.map((line) => [line.name, line.text].filter(Boolean).join(': '))].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
});
defineExpose({ found, width });
</script>

<template>
  <div class="plot" :class="{ 'plot--roomy': isRoomy }" :dir="isTime ? 'ltr' : undefined" :style="{ '--count': count, '--head': `${over}px`, '--spare': tick ? '40px' : '0px', '--way': way, blockSize: `${height}px` }">
    <div v-if="tick" class="plot__axis" aria-hidden="true">
      <span v-for="value in scale.ticks" :key="value"><b :style="{ insetBlockStart: percent((scale.high - value) / scale.span) }">{{ tick(value) }}</b><i>{{ tick(value) }}</i></span>
    </div>
    <div ref="field" class="plot__field">
      <div class="plot__marks" aria-hidden="true">
        <template v-if="tick"><i v-for="value in scale.ticks" :key="value" class="plot__rule" :class="{ 'plot__rule--nought': value === 0 }" :style="{ insetBlockStart: percent((scale.high - value) / scale.span) }" /></template>
        <i v-else-if="scale.low <= 0 && scale.high >= 0" class="plot__rule plot__rule--nought" :style="{ insetBlockStart: percent(scale.high / scale.span) }" />
        <i v-if="band && shown !== null" class="plot__band" :style="{ '--at': shown }" />
        <slot :at="shown" :found="found" :width="width" />
      </div>
      <!-- One figure stands over its mark. Several float beside the finger, on the side that has the room. -->
      <div v-if="reading" class="plot__reading" :class="head > 0 ? 'plot__reading--mark' : ['plot__reading--beside', { 'plot__reading--back': middle(shown) > 0.5 }]" :style="{ '--x': middle(shown), '--y': rise }" aria-hidden="true">
        <p v-if="head > 0" class="plot__pill" :dir="direction"><span v-if="reading.name">{{ isolateFigures(reading.name) }}</span><strong>{{ reading.lines[0]?.text }}</strong><em v-if="reading.note">{{ isolateFigures(reading.note) }}</em></p>
        <div v-else class="plot__panel drawn__float" :dir="direction">
          <p>{{ isolateFigures(reading.name) }}<em v-if="reading.note">{{ ' ' }}{{ isolateFigures(reading.note) }}</em></p>
          <dl><div v-for="line in reading.lines" :key="line.key"><dt><i v-if="line.look" class="drawn__key" :class="`is-${line.look}`" :style="line.colour ? { '--of': line.colour } : null" />{{ isolateFigures(line.name) }}</dt><dd>{{ line.text }}</dd></div></dl>
        </div>
      </div>
      <div
        class="plot__hold" tabindex="0" role="slider" :aria-label="label" aria-orientation="horizontal" aria-valuemin="1" :aria-valuemax="count" :aria-valuenow="found === null ? undefined : found + 1" :aria-valuetext="spoken"
        @pointermove="on.pointermove" @pointerleave="on.pointerleave" @pointerdown="on.pointerdown" @click="on.click" @keydown="on.keydown" @focus="isAsked = true" @blur="isAsked = false"
      />
    </div>
    <div v-if="!noNames" class="plot__names" aria-hidden="true">
      <span v-for="(name, index) in names" :key="index" :class="{ 'is-at': index === found && (stays || shown !== null) }" :style="isRoomy ? null : { '--x': middle(index) }"><b v-if="written.has(index)" :dir="direction">{{ isolateFigures(name) }}</b></span>
    </div>
  </div>
</template>

<style scoped>
.plot { position: relative; display: grid; grid-template: var(--head) minmax(0, 1fr) auto / auto minmax(0, 1fr); min-inline-size: 0; font-size: var(--type-0); color: var(--text-3); }
.plot__axis { grid-area: 2 / 1; position: relative; min-inline-size: 0; padding-inline-end: var(--space-3); }
.plot__axis span { display: block; block-size: 0; }
.plot__axis b { position: absolute; inset-inline-start: 0; font-weight: 400; line-height: var(--leading-tight); transform: translateY(-50%); white-space: nowrap; }
/* As wide as the widest of them: a second copy that takes room and is not seen. */
.plot__axis i { display: block; block-size: 0; overflow: hidden; font-style: normal; white-space: nowrap; visibility: hidden; }
.plot__field { grid-area: 2 / 2; position: relative; container-type: size; min-inline-size: 0; }
.plot__marks { position: absolute; inset: 0; }
.plot__rule { position: absolute; inset-inline: 0; block-size: 1px; background: color-mix(in srgb, var(--line) 70%, transparent); }
.plot__rule--nought { background: var(--edge); opacity: 0.7; }
.plot__band { position: absolute; inset-block: calc(-0.5 * var(--head)) 0; inset-inline-start: 0; inline-size: calc(100% / var(--count)); border-radius: 8px; background: var(--up); transform: translateX(calc(var(--at) * 100%)); }
.plot__hold { position: absolute; inset-block: calc(-1 * var(--head)) -28px; inset-inline: 0; cursor: crosshair; touch-action: pan-y; border-radius: var(--corner-inner); outline: 0; }
.plot__hold:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
/* Its place is a share of the width: at the edges it stays inside, and only `transform` runs. */
.plot__reading {
    position: absolute; z-index: 2; inset-inline-start: 0; pointer-events: none; transition: transform var(--time-quick) var(--spring);
}
.plot__reading--mark { inset-block-start: 0; transform: translate(calc(var(--way) * clamp(min(0px, 100cqw - 100%), var(--x) * 100cqw - 50%, 100cqw - 100%)), calc(var(--y) * 100cqh - 100% - 8px)); }
.plot__reading--mark { inline-size: max-content; max-inline-size: calc(100cqw + var(--spare)); }
.plot__pill { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 6px; margin: 0; padding: 4px 12px; border-radius: 14px; background: var(--bone); color: var(--on-bone); font-size: var(--type-1); line-height: var(--leading-body); white-space: nowrap; }
.plot__pill strong { font-weight: 500; }
.plot__pill :is(span, em) { font-style: normal; font-size: var(--type-0); opacity: 0.82; }
.plot__reading--beside { inset-block-start: 0; transform: translateX(calc(var(--way) * (var(--x) * 100cqw + 14px))); }
.plot__reading--back { transform: translateX(calc(var(--way) * (var(--x) * 100cqw - 100% - 14px))); }
.plot__panel { inline-size: max-content; max-inline-size: min(280px, 78cqw); padding: 10px 14px; }
.plot__panel p { margin: 0 0 4px; color: var(--text-2); }
.plot__panel p em { font-style: normal; color: var(--text-3); }
.plot__panel dl { margin: 0; display: grid; grid-template-columns: auto auto; gap: 2px var(--space-4); }
.plot__panel dl > div { display: contents; }
.plot__panel dt { display: flex; align-items: center; gap: 6px; min-inline-size: 0; color: var(--text-2); }
.plot__panel dd { margin: 0; direction: ltr; text-align: end; font-size: var(--type-1); font-weight: 500; color: var(--text); white-space: nowrap; }
.plot__names { grid-area: 3 / 2; position: relative; block-size: 28px; container-type: inline-size; line-height: var(--leading-head); }
.plot__names span { position: absolute; inset-block-start: 9px; inset-inline-start: 0; white-space: nowrap; transform: translateX(clamp(0px, calc(var(--x) * 100cqw - 50%), calc(100cqw - 100%))); }
.plot__names b { font-weight: inherit; }
.plot__names .is-at { color: var(--text); font-weight: 500; }
.plot--roomy .plot__names { display: grid; grid-template-columns: repeat(var(--count), minmax(0, 1fr)); block-size: auto; min-block-size: 28px; padding-block-start: 8px; }
.plot--roomy .plot__names span { position: static; transform: none; padding-inline: 3px; text-align: center; white-space: normal; display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow-wrap: anywhere; }
</style>
