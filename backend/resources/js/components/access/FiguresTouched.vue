<script setup>
/*
 * Which figures the faults in the data spoil: a row for each figure, a bead for each cause, the gravest first. Coral is critical or high, amber
 * is medium, a ring is low. The row that is pressed narrows the list to what spoils that figure; pressed again it lets go.
 *
 *     <FiguresTouched v-model="figure" :figures="[{ key, name, causes: ['critical', 'medium'] }]" :label="…" />
 */
import { computed } from 'vue';
import FirstFew from '../FirstFew.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    figures: { type: Array, required: true },
    label: { type: String, required: true },
    most: { type: Number, default: 10 },
});
const chosen = defineModel({ type: String, default: null });
const { t } = useI18n();
/** What a bead means, once, for those that are there. */
const graves = computed(() => ['critical', 'high', 'medium', 'low'].filter((grave) => props.figures.some(({ causes }) => causes.includes(grave))));
</script>

<template>
  <div class="touched" role="group" :aria-label="label">
    <FirstFew v-slot="{ rows }" :rows="figures" :most="most">
      <ul class="touched__rows">
        <li v-for="one in rows" :key="one.key">
          <button type="button" class="touched__row" :aria-pressed="chosen === one.key ? 'true' : 'false'" @click="chosen = chosen === one.key ? null : one.key">
            <span>{{ one.name }}</span>
            <span class="touched__causes"><i v-for="(cause, n) in one.causes" :key="n" :class="`touched__${cause}`" :title="t(`quality.severity.${cause}`)" aria-hidden="true" /><b>{{ one.causes.length }}</b></span>
          </button>
        </li>
      </ul>
    </FirstFew>
    <p class="touched__key"><span v-for="grave in graves" :key="grave" class="touched__causes"><i :class="`touched__${grave}`" aria-hidden="true" />{{ t(`quality.severity.${grave}`) }}</span></p>
  </div>
</template>

<style scoped>
.touched { container-type: inline-size; }
.touched__rows { display: grid; gap: 0 var(--space-6); margin: 0; padding: 0; list-style: none; }
@container (min-width: 560px) { .touched__rows { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.touched__rows li { min-inline-size: 0; border-block-end: 1px solid var(--line); }
.touched__row { position: relative; display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); inline-size: 100%; min-block-size: 44px; padding: var(--space-1) 0; border: 0; background: none; color: var(--text); font: inherit; font-size: var(--type-2); line-height: var(--leading-head); text-align: start; cursor: pointer; }
.touched__row::before { content: ''; position: absolute; inset: var(--space-1) calc(-1 * var(--space-2)); border-radius: var(--corner-small); }
.touched__row:hover::before { background: color-mix(in srgb, var(--text) 6%, transparent); }
.touched__row[aria-pressed='true']::before { background: color-mix(in srgb, var(--text) 13%, transparent); }
.touched__row > * { position: relative; }
.touched__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-3) 0 0; color: var(--text-2); font-size: var(--type-1); }
.touched__causes { display: flex; flex: none; align-items: center; gap: var(--space-1); }
.touched__causes i { box-sizing: border-box; inline-size: 16px; block-size: 16px; border-radius: var(--corner-pill); background: var(--amber-hue); }
.touched__causes b { min-inline-size: 1.6em; font-weight: var(--weight-name); text-align: end; }
.touched__causes .touched__critical { background: var(--coral-hue); box-shadow: 0 0 0 2px color-mix(in srgb, var(--coral-hue) 45%, transparent); }
.touched__causes .touched__high { background: var(--coral-hue); }
.touched__causes .touched__low, .touched__causes .touched__none { border: 2px solid var(--amber-hue); background: none; }
</style>
