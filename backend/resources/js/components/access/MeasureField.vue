<script setup>
/*
 * Every figure that was asked of two sides, a row for each, and in it a point for each period, from the oldest to the newest: whole and
 * quiet where both said the same, large and coral where they did not, hatched where one of them could not answer. The row that is pressed
 * is the one read under it. Time runs from left to right in both languages.
 *
 *     <MeasureField v-model="open" :rows="[{ key, name, under, says, periods: [{ key, name, state: 'agrees' | 'differs' | 'unknown' }] }]" :label="…">
 *         <template #end="{ row }"> the largest difference </template>
 *     </MeasureField>
 */
import { computed } from 'vue';

const props = defineProps({
    rows: { type: Array, required: true },
    label: { type: String, required: true },
    /** What stands over the first and the last point: the first period and the last. */
    from: { type: String, default: null },
    to: { type: String, default: null },
    /** What the last column says. */
    end: { type: String, default: null },
});
const chosen = defineModel({ type: String, default: null });
const most = computed(() => Math.max(1, ...props.rows.map(({ periods }) => periods.length)));
</script>

<template>
  <div class="field" :style="{ '--periods': most }">
    <div class="field__head" aria-hidden="true"><span /><span class="field__days"><bdi>{{ from }}</bdi><bdi>{{ to }}</bdi></span><span class="field__end">{{ end }}</span></div>
    <ul :aria-label="label">
      <li v-for="row in rows" :key="row.key">
        <button type="button" class="field__row" :aria-pressed="chosen === row.key ? 'true' : 'false'" @click="chosen = row.key">
          <span class="field__name"><span>{{ row.name }}</span><small v-if="row.under"><bdi>{{ row.under }}</bdi></small></span>
          <span class="field__points" aria-hidden="true"><i v-for="one in row.periods" :key="one.key" :class="`is-${one.state}`" :title="one.name" /></span>
          <span class="sr-only">{{ row.says }}</span>
          <span class="field__end"><slot name="end" :row="row" /></span>
        </button>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.field { container-type: inline-size; }
.field ul { margin: 0; padding: 0; list-style: none; }
.field__head, .field__row { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 8fr) minmax(0, 4fr); align-items: center; gap: var(--space-4); }
.field__head { margin-block-end: var(--space-1); color: var(--text-3); font-size: var(--type-1); }
.field__days { display: flex; justify-content: space-between; direction: ltr; }
.field__end { min-inline-size: 0; text-align: end; font-weight: var(--weight-name); }
.field__head .field__end { font-weight: var(--weight-text); }
.field__row { position: relative; inline-size: 100%; min-block-size: 44px; padding: 0; border: 0; background: none; color: inherit; font: inherit; line-height: var(--leading-head); text-align: start; cursor: pointer; }
.field__row::before { content: ''; position: absolute; inset: 1px calc(-1 * var(--space-3)); border-radius: var(--corner-small); }
.field__row:hover::before { background: color-mix(in srgb, var(--text) 6%, transparent); }
.field__row[aria-pressed='true']::before { background: color-mix(in srgb, var(--text) 13%, transparent); }
.field__row > :not(.sr-only) { position: relative; }
.field__name { display: grid; font-weight: var(--weight-word); }
.field__name small { color: var(--text-3); font-size: var(--type-1); font-weight: var(--weight-text); }
.field__points { display: grid; grid-template-columns: repeat(var(--periods), minmax(0, 1fr)); direction: ltr; align-items: center; justify-items: center; }
.field__points i { box-sizing: border-box; inline-size: 12px; max-inline-size: 90%; aspect-ratio: 1; border-radius: var(--corner-pill); background: var(--teal-hue); }
.field__points .is-differs { inline-size: 26px; background: var(--coral-hue); }
.field__points .is-unknown { inline-size: 14px; border: 1.5px dashed var(--text-2); background: none; }
@container (max-width: 560px) {
  .field__head { grid-template-columns: minmax(0, 1fr); }
  .field__head > :not(.field__days) { display: none; }
  .field__row { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); padding-block: var(--space-3); }
  .field__points { grid-column: 1 / -1; grid-row: 2; min-block-size: 26px; }
}
</style>
