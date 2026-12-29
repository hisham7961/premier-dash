<script setup>
/*
 * How much of a company its recorded holdings account for. The part nobody has recorded is drawn,
 * because a bar that ended at what is known would read as the whole.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { percentage } from '../../../lib/entityWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A row of `classes` from `/legal/entities/{id}/ownership`. */
    holding: { type: Object, required: true },
    /** Say which class of shares it is, where there is more than one. */
    named: { type: Boolean, default: false },
});

const { t } = useI18n();
const parts = computed(() => props.holding.holders.map((fact) => ({ key: fact.id, share: Number(fact.value.percentage) })));
/** A register that adds up to more than the whole is drawn to its own length, and said to be wrong. */
const whole = computed(() => Math.max(100, Number(props.holding.total)));
const says = computed(() => t(`legal.owners.${props.holding.state}`, { known: percentage(props.holding.total), rest: percentage(props.holding.unknown) }));
</script>

<template>
  <div class="holding">
    <h3 v-if="named" class="holding__class"><bdi>{{ holding.class ?? t('legal.owners.noClass') }}</bdi></h3>
    <p class="holding__says" :class="{ 'holding__says--wrong': holding.state === 'over_one_hundred' }">{{ isolateFigures(says) }}</p>
    <div class="holding__bar" aria-hidden="true">
      <span v-for="part in parts" :key="part.key" class="holding__part" :style="{ inlineSize: `${(part.share / whole) * 100}%` }" />
      <span v-if="holding.state === 'incomplete'" class="holding__rest" />
    </div>
  </div>
</template>

<style scoped>
.holding + .holding { margin-block-start: var(--space-4); }
.holding__class { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-muted); }
.holding__says { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.holding__says--wrong { color: var(--danger-text); }
.holding__bar { display: flex; gap: var(--space-1); block-size: 12px; }
.holding__part { min-inline-size: 2px; background: var(--brand-fill); }
.holding__part:first-child { border-start-start-radius: var(--corner-mark); border-end-start-radius: var(--corner-mark); }
.holding__part:last-child, .holding__rest { border-start-end-radius: var(--corner-mark); border-end-end-radius: var(--corner-mark); }
.holding__rest { flex: 1; border: 1px dashed var(--border-control); }
</style>
