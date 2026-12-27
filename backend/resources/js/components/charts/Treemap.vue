<script setup>
/*
 * A whole in tiles as large as their parts: for many parts, where a list would be long and the few that matter should
 * be seen at once. The names stand where there is room; the finger and the table have all of them.
 *
 *     <Treemap :items="[{ key: 1, name: 'Sidra', value: '288110.500', to: '/customers/1' }]" currency="KWD" />
 */
import { computed, ref } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { isolateFigures } from '../figureText.js';
import { usePointer } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, percent } from './scale.js';
import { squaresOf } from './squares.js';
import { useWidth } from './width.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, value, isRest?, to? }]` */
    items: { type: Array, required: true },
    height: { type: Number, default: 320 },
});
const at = defineModel('at', { type: Number, default: null });
const say = useSay(props);
const { t, tn } = say;
const field = ref(null);
const width = useWidth(field, 640);
const map = computed(() => squaresOf(props.items, width.value / props.height));
const tiles = computed(() => map.value.tiles.map((tile) => {
    const [wide, tall] = [tile.wide * width.value, tile.tall * props.height];

    return { ...tile, isNamed: wide > 72 && tall > 34, lines: tall > 60 ? 2 : 1, isFull: wide > 104 && tall > 76, step: Math.round(14 + 20 * Math.sqrt(tile.share / (map.value.tiles[0]?.share || 1))) };
}));
const left = (test) => map.value.left.filter(test).map(({ name }) => name);
const listed = (names) => (names.length > 4 ? `${names.slice(0, 4).join('، ')} …` : names.join('، '));
const said = computed(() => {
    const [unknown, none] = [left(({ value }) => known(value) === null), left(({ value }) => known(value) !== null)];

    return [...(unknown.length > 0 ? [tn('chart.kit.unknown', unknown.length, { n: unknown.length, names: listed(unknown) })] : []), ...(none.length > 0 ? [tn('chart.kit.none', none.length, { n: none.length, names: listed(none) })] : []), ...props.notes];
});
const { at: found, on } = usePointer({
    count: () => tiles.value.length, chosen: at, to: (index) => tiles.value[index]?.item.to ?? null, mirrored: () => field.value !== null && globalThis.getComputedStyle(field.value).direction === 'rtl',
    find: (event, box) => {
        const isMirrored = globalThis.getComputedStyle(field.value).direction === 'rtl';
        const across = (event.clientX - box.left) / box.width;
        const [x, y] = [isMirrored ? 1 - across : across, (event.clientY - box.top) / box.height];
        const index = tiles.value.findIndex((tile) => x >= tile.x && x <= tile.x + tile.wide && y >= tile.y && y <= tile.y + tile.tall);

        return index < 0 ? null : index;
    },
});
const spoken = computed(() => { const tile = tiles.value[found.value]; return tile ? `${tile.item.name}: ${say.full(tile.item.value)} (${say.share(tile.share)})` : undefined; });
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), t('chart.kit.amount'), t('chart.kit.share')], rows: [...map.value.tiles.map(({ item, share }) => ({ key: item.key, cells: [item.name, say.full(item.value), say.share(share)] })), ...map.value.left.map((item) => ({ key: item.key, cells: [item.name, say.full(item.value), ''] }))] });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :notes="said" :table="table" :height="height" :state="state === 'ready' && tiles.length === 0 ? 'empty' : state">
    <div ref="field" class="land" :style="{ blockSize: `${height}px` }">
      <div v-for="(tile, index) in tiles" :key="tile.item.key" class="land__tile" :class="{ 'is-at': index === found, 'is-rest': tile.item.isRest }" :style="{ insetInlineStart: percent(tile.x), insetBlockStart: percent(tile.y), inlineSize: percent(tile.wide), blockSize: percent(tile.tall), '--much': `${tile.step}%` }" aria-hidden="true">
        <p v-if="tile.isNamed" :style="{ '--lines': tile.lines }"><bdi>{{ tile.item.name }}</bdi></p>
        <p v-if="tile.isFull" class="land__figure"><strong>{{ say.short(tile.item.value) }}</strong> <span>{{ say.share(tile.share) }}</span></p>
      </div>
      <div class="land__hold" tabindex="0" role="slider" :aria-label="label || title || ''" aria-valuemin="1" :aria-valuemax="tiles.length" :aria-valuenow="found === null ? undefined : found + 1" :aria-valuetext="spoken" @pointermove="on.pointermove" @pointerleave="on.pointerleave" @pointerdown="on.pointerdown" @click="on.click" @keydown="on.keydown" />
    </div>
    <p class="land__say" aria-hidden="true">{{ spoken ? isolateFigures(spoken) : '' }}</p>
  </ChartFrame>
</template>

<style scoped>
.land { position: relative; margin: -1.5px; }
.land__tile { position: absolute; display: flex; flex-direction: column; justify-content: space-between; padding: 0; border: 1.5px solid transparent; border-radius: 13px; background: color-mix(in oklab, var(--text) var(--much), var(--behind)); background-clip: padding-box; overflow: hidden; color: var(--text); }
.land__tile p { margin: 0; padding: 0 13px; overflow: hidden; font-size: var(--type-1); line-height: 1.4; }
.land__tile bdi { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: var(--lines); overflow-wrap: anywhere; }
.land__tile p:first-child { padding-block-start: 8px; }
.land__tile .land__figure { flex: none; padding-block-end: 9px; white-space: nowrap; }
.land__figure strong { font-size: var(--type-3); font-weight: 500; }
.land__figure span { font-size: var(--type-0); }
.land__tile.is-rest { background: var(--hatching); background-clip: padding-box; box-shadow: inset 0 0 0 1px var(--line); }
.land__tile.is-at { background: var(--bone); background-clip: padding-box; color: var(--on-bone); }
.land__hold { position: absolute; inset: 0; cursor: crosshair; touch-action: pan-y; }
.land__hold:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 3px; border-radius: 13px; }
.land__say { min-block-size: 20px; margin: var(--space-2) 0 0; color: var(--text-2); font-size: var(--type-0); }
</style>
