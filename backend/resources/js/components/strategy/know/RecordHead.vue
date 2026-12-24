<script setup>
/* What a record is, how it stands, and what can be done with it: above the parts of a record that is open. */
import SaidLines from '../SaidLines.vue';
import StandingChip from '../StandingChip.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    name: { type: String, required: true },
    about: { type: String, default: null },
    /** The state of the row: proposed, confirmed, refused, archived, superseded, withdrawn. */
    state: { type: String, required: true },
    stateName: { type: String, required: true },
    standing: { type: String, default: null },
    /** Why it was found. */
    why: { type: Array, default: () => [] },
});
const { t } = useI18n();
const TONES = { proposed: 'warning', confirmed: 'positive', refused: 'neutral' };
</script>

<template>
  <header class="what">
    <p v-if="about" class="what__about">{{ isolateFigures(about) }}</p>
    <h2><bdi>{{ name }}</bdi></h2>
    <div class="what__chips">
      <StatusChip :tone="TONES[state] ?? 'neutral'" :label="stateName" />
      <StandingChip v-if="standing" :standing="standing" />
      <slot name="chips" />
    </div>
    <SaidLines :said="why" :title="why.length > 0 ? t('strategy.know.record.why') : null" />
    <slot />
  </header>
</template>

<style scoped>
.what { display: grid; justify-items: start; gap: 10px; min-width: 0; }
.what h2 { margin: 0; max-width: 46rem; font-size: 22px; line-height: 1.5; font-weight: 700; color: var(--text); overflow-wrap: anywhere; }
.what__about { margin: 0 0 -8px; font-size: 14px; color: var(--text-muted); }
.what__chips { display: flex; flex-wrap: wrap; gap: 8px; }
</style>
