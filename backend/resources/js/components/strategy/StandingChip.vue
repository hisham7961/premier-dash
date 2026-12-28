<script setup>
/*
 * How far a statement can be relied on, in words. What the company or somebody else said is plain text; an estimate wears
 * the hatching it has in every chart, and only sources that disagree take a colour, because somebody has to settle them.
 */
import { computed } from 'vue';
import UiIcon from '../UiIcon.vue';
import { useI18n } from '../../i18n/index.js';
import { useUsual } from '../../composables/useUsual.js';

const props = defineProps({
    /** One of `Standing::ALL`. */
    standing: { type: String, required: true },
});

const { t } = useI18n();
const usual = useUsual();
/** Said once under the list it stands in, and here only to whoever hears it. */
const isUsual = computed(() => usual.value.standing === props.standing);
</script>

<template>
  <span class="stand" :class="[`stand--${standing}`, { 'sr-only': isUsual }]">
    <UiIcon v-if="standing === 'conflicting'" name="watch" :size="14" />
    <span v-else-if="standing === 'estimated'" class="stand__guess" aria-hidden="true" />
    {{ t(`strategy.parts.standing.${standing}`) }}
  </span>
</template>

<style scoped>
.stand:not(.sr-only) { display: inline-flex; align-items: center; gap: var(--space-1); max-width: 100%; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.stand--conflicting:not(.sr-only) { color: var(--watch); }
.stand__guess { flex: none; inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 4px); }
</style>
