<script setup>
/*
 * What was used of what is allowed, a scale each: full as far as it was used, hatched as far as it is expected to come, and a mark where the
 * limit stands. Where there is no limit the
 * scale ends with what is expected, and with neither the figure stands alone.
 *
 *     <UseScales :scales="[{ key, name, used, count, expected, most, says }]" />   `expected` and `most` may be null; `count` is what is used in its own words, `says` the line under it. `slim` for many in one block: a line and a thin scale each.
 */
import { computed } from 'vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ scales: { type: Array, required: true }, slim: { type: Boolean, default: false } });
const { locale } = useI18n();
const drawn = computed(() => props.scales.map((one) => {
    const end = Math.max(one.used, one.expected ?? 0, one.most ?? 0) || 1;
    const at = (value) => `${(value / end) * 100}%`;

    return { ...one, count: one.count ?? formatNumber(one.used, { locale: locale.value }), full: at(one.used), due: one.expected > one.used ? at(one.expected) : null, limit: one.most ? at(one.most) : null, isOver: one.most !== null && one.most !== undefined && one.used >= one.most };
}));
</script>

<template>
  <ul class="scales" :class="{ 'is-slim': slim }">
    <li v-for="one in drawn" :key="one.key" :class="{ 'is-over': one.isOver }">
      <p><b :class="{ num: !/[\u0600-\u06ff]/.test(one.count) }">{{ one.count }}</b><span>{{ one.name }}</span></p>
      <span v-if="one.due || one.limit" class="scales__room" aria-hidden="true"><i v-if="one.due" class="is-due" :style="{ inlineSize: one.due }" /><i v-if="one.used > 0" :style="{ inlineSize: one.full }" /><em v-if="one.limit" :style="{ insetInlineStart: one.limit }" /></span>
      <small v-if="one.says">{{ isolateFigures(one.says) }}</small>
    </li>
  </ul>
</template>

<style scoped>
.scales { display: grid; gap: var(--space-4); margin: auto 0 0; padding: 0; list-style: none; }
.scales li { display: grid; gap: var(--space-2); }
.scales p { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-2); line-height: var(--leading-head); }
.scales b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.scales__room { position: relative; display: block; block-size: 18px; border-radius: var(--corner-pill); background: color-mix(in srgb, currentColor 14%, transparent); }
.scales i { position: absolute; inset-block: 0; inset-inline-start: 0; min-inline-size: 6px; border-radius: var(--corner-pill); background: currentColor; }
.scales .is-due { background: repeating-linear-gradient(135deg, currentColor 0 2px, transparent 2px 6px); opacity: .55; }
.scales .is-over i:not(.is-due) { background: var(--coral-hue); }
.scales em { position: absolute; inset-block: -4px; inline-size: 4px; margin-inline-start: -4px; border-radius: var(--corner-pill); background: currentColor; }
.scales small { font-size: var(--type-1); line-height: var(--leading-head); opacity: .85; }
.scales.is-slim { gap: var(--space-3); }
.scales.is-slim li { grid-template-columns: minmax(max-content, 1fr) minmax(0, auto); align-items: baseline; gap: var(--space-1) var(--space-3); }
.scales.is-slim p { font-size: var(--type-1); }
.scales.is-slim b { font-size: var(--type-3); white-space: nowrap; }
.scales.is-slim small { min-inline-size: 0; text-align: end; }
.scales.is-slim .scales__room { order: 1; grid-column: 1 / -1; block-size: 8px; }
.scales.is-slim em { inset-block: -3px; inline-size: 3px; margin-inline-start: -3px; }
</style>
