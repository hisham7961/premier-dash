<script setup>
/* What was taken in, less what was kept back on the way, down to what was expected: each part a bar where the one before it ended. */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import ViewFigure from '../ViewFigure.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ gross: { type: Object, default: null }, way: { type: Array, required: true }, expected: { type: Object, default: null } });
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.ties.${key}`);
const numberOf = (metric) => Number(metric?.value ?? 0);
const whole = computed(() => Math.max(numberOf(props.gross), props.way.reduce((sum, { amount }) => sum + Math.abs(numberOf(amount)), 0)) || 1);
const share = (value) => `${Math.min(100, Math.max(0.6, (Math.abs(value) / whole.value) * 100))}%`;
const rows = computed(() => {
    let left = numberOf(props.gross);
    const parts = props.way.map((part) => {
        const value = numberOf(part.amount);
        const from = Math.min(left, left - value);
        left -= value;

        return { key: part.key, name: sentenceOf(part.title, locale.value), metric: part.amount, isPart: true, wide: share(value), from: props.gross ? `${(Math.max(0, from) / whole.value) * 100}%` : '0%' };
    });

    return [...(props.gross ? [{ key: 'gross', name: word('gross'), metric: props.gross, wide: share(numberOf(props.gross)), from: '0%' }] : []), ...parts, ...(props.gross && props.expected ? [{ key: 'expected', name: word('expected'), metric: props.expected, wide: share(numberOf(props.expected)), from: '0%' }] : [])];
});
</script>

<template>
  <div class="keeps">
    <dl class="kept">
      <div v-for="row in rows" :key="row.key" :class="{ 'is-part': row.isPart }">
        <dt>{{ row.name }}</dt>
        <span class="kept__track" aria-hidden="true"><Stretch :hue="row.isPart ? 'coral' : 'azure'" :round="6" :style="{ inlineSize: row.wide, marginInlineStart: row.from }" /></span>
        <dd><ViewFigure :metric="row.metric" :signed="row.isPart" /></dd>
      </div>
    </dl>
    <p class="kept__note">{{ word('lessOf') }}</p>
  </div>
</template>

<style scoped>
.keeps { container-type: inline-size; }
.kept { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; }
.kept div { display: grid; grid-template-columns: minmax(96px, 160px) minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-4); }
dt { font-size: var(--type-1); color: var(--text-2); }
dd { min-inline-size: 128px; margin: 0; text-align: end; font-weight: var(--weight-figure); }
.is-part dd { font-weight: var(--weight-text); }
.kept__track { display: block; block-size: 28px; }
.kept__track > * { block-size: 28px; }
.kept__note { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@container (max-width: 520px) { .kept div { grid-template-columns: minmax(0, 1fr) auto; } .kept__track { grid-column: 1 / -1; grid-row: 2; block-size: 20px; } .kept__track > * { block-size: 20px; } }
</style>
