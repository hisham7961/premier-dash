<script setup>
/*
 * Where the result that was tested stands among what others were found to have: the range from the lowest to the highest, and a post
 * where the result is. It says where, and never whether the price is right. With no range on record the way is hatched.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { measured } from '../../../lib/crossBorder.js';
import { useI18n } from '../../../i18n/index.js';
import Stretch from '../../marks/Stretch.vue';

const props = defineProps({
    /** A pricing file: `range_low`, `range_high`, `tested_result`, `range_unit`. */
    file: { type: Object, required: true },
    small: Boolean,
});

const { t } = useI18n();
const number = (value) => (value === null || value === undefined ? null : Number(value));
const low = computed(() => number(props.file.range_low));
const high = computed(() => number(props.file.range_high));
const result = computed(() => number(props.file.tested_result));
const hasRange = computed(() => low.value !== null && high.value !== null);
/** The scale leaves as much room outside the range as the furthest of the three needs, so that a result outside is seen outside. */
const scale = computed(() => {
    const known = [low.value, high.value, result.value].filter((value) => value !== null);
    const [least, most] = [Math.min(...known), Math.max(...known)];
    const room = (most - least || Math.abs(most) || 1) * 0.35;

    return { from: least - room, wide: most - least + 2 * room };
});
const at = (value) => `${((value - scale.value.from) / scale.value.wide) * 100}%`;
const said = (value) => measured(value, props.file.range_unit);
</script>

<template>
  <div class="among" :class="{ 'among--small': small }">
    <div class="among__way" aria-hidden="true">
      <Stretch v-if="!hasRange" look="unknown" />
      <i v-else class="among__range" :style="{ insetInlineStart: at(low), inlineSize: `${((high - low) / scale.wide) * 100}%` }" />
      <i v-if="result !== null" class="among__post" :style="{ insetInlineStart: hasRange ? at(result) : '50%' }" />
    </div>
    <p v-if="!small || !hasRange">{{ t('legal.crossBorder.pricing.range') }} <b>{{ hasRange ? isolateFigures(t('legal.crossBorder.pricing.rangeText', { low: said(file.range_low), high: said(file.range_high) })) : t('legal.crossBorder.pricing.notStated') }}</b></p>
  </div>
</template>

<style scoped>
.among__way { position: relative; block-size: 72px; margin-block: var(--space-3); border-radius: var(--corner-inner); box-shadow: inset 0 0 0 1px var(--line); }
.among__way .stretch { inline-size: 100%; block-size: 100%; }
.among__way i { position: absolute; inset-block: 0; }
.among__range { background: var(--sky-fill); border-radius: var(--corner-inner); }
.among .among__post { inset-block: -12px; inline-size: 4px; margin-inline-start: calc(var(--space-1) / -2); border-radius: var(--corner-pill); background: var(--text); box-shadow: 0 0 0 3px var(--tile); }
.among p { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.among b { color: var(--text); }
.among--small .among__way { block-size: 24px; margin-block: var(--space-2); }
.among--small .among__post { inset-block: -6px; }
</style>
