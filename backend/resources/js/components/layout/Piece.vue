<script setup>
/*
 * A piece of the page, drawn: its outline is one path, so that a corner can be cut out of it and the light still runs along the
 * whole edge.
 *
 *     <Piece hue="violet" :cuts="{ te: [60, 60] }"> … <template #cut><button …/></template></Piece>
 *
 * `hue` is a block of colour by its matter (`design/tokens.json`), `ink` the piece that stays black in the light theme, `glass`
 * the one that lies over a drawing, `bare` no ground at all. What stands in `cut` stands in the first of the cuts. `grips` are cuts for a neighbour: they are only
 * there while the composition round it says the two stand beside each other (`Gripping`). A cut is `[wide, high]` as `lib/pieces.js` reads it.
 *
 * As a `section` it is a group and no place to jump to: whoever goes from place to place finds the lists and the parts of the page.
 */
import { computed, inject, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { pieceOf } from '../../lib/pieces.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    as: { type: String, default: 'div' },
    hue: { type: String, default: null },
    cuts: { type: Object, default: () => ({}) },
    grips: { type: Object, default: () => ({}) },
    radius: { type: Number, default: 28 },
    gap: { type: Number, default: 10 },
});

const { locale } = useI18n();
const gripping = inject('gripping', null);
const host = ref(null);
const size = ref([0, 0]);
const id = useId();
let watching = null;
const measure = () => { const el = host.value; if (el && (el.offsetWidth !== size.value[0] || el.offsetHeight !== size.value[1])) size.value = [el.offsetWidth, el.offsetHeight]; };
onMounted(() => {
    measure();
    if (typeof ResizeObserver !== 'undefined') { watching = new ResizeObserver(measure); watching.observe(host.value, { box: 'border-box' }); }
});
onBeforeUnmount(() => watching?.disconnect());

const all = computed(() => ({ ...(gripping?.value ? props.grips : {}), ...props.cuts }));
const outline = computed(() => (props.hue !== 'bare' && size.value[0] > 0 ? pieceOf(size.value[0] - 1, size.value[1] - 1, props.radius, all.value, locale.value === 'ar') : null));
const cut = computed(() => Object.entries(props.cuts)[0] ?? null);
const place = computed(() => {
    if (!cut.value) return null;
    const [corner, [w, h]] = cut.value;

    return { inlineSize: `${w - props.gap}px`, blockSize: `${h - props.gap}px`, [corner[0] === 't' ? 'insetBlockStart' : 'insetBlockEnd']: 0, [corner[1] === 'e' ? 'insetInlineEnd' : 'insetInlineStart']: 0 };
});
const ground = computed(() => ({ ink: 'ink', glass: 'piece--glass', bare: 'piece--bare' })[props.hue] ?? (props.hue ? `block block--${props.hue}` : null));
</script>

<template>
  <component :is="as" ref="host" class="piece" :class="[ground, { 'piece--drawn': outline }]" :role="as === 'section' ? 'group' : null">
    <svg v-if="outline" class="piece__form" :width="size[0]" :height="size[1]" aria-hidden="true" focusable="false">
      <defs>
        <linearGradient :id="`${id}f`" x1="0.1" y1="0" x2="0.5" y2="1"><stop offset="0" class="piece__a" /><stop offset="1" class="piece__b" /></linearGradient>
        <linearGradient :id="`${id}l`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" class="piece__la" /><stop offset="0.5" class="piece__lb" /><stop offset="1" class="piece__lb" /></linearGradient>
      </defs>
      <path class="piece__path" :d="outline" transform="translate(.5 .5)" :fill="`url(#${id}f)`" :stroke="`url(#${id}l)`" />
    </svg>
    <slot />
    <div v-if="$slots.cut" class="piece__cut" :style="place"><slot name="cut" /></div>
  </component>
</template>

<style scoped>
.piece { position: relative; isolation: isolate; min-width: 0; color: var(--text); border-radius: var(--corner-tile); }
.piece.ink { background: none; }
.piece:not(.piece--drawn, .piece--bare) { background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); }
.piece__form { position: absolute; inset: 0; z-index: -1; max-inline-size: 100%; overflow: clip; pointer-events: none; filter: var(--shade-under); }
.piece__a { stop-color: var(--fill-a); }
.piece__b { stop-color: var(--fill-b); }
.piece__la { stop-color: var(--lit-a); }
.piece__lb { stop-color: var(--lit-b); }
.piece__cut { position: absolute; display: grid; }
.piece--glass { --fill-a: color-mix(in srgb, var(--float) 78%, transparent); --fill-b: color-mix(in srgb, var(--tile) 62%, transparent); backdrop-filter: blur(14px) saturate(1.3); }
</style>
