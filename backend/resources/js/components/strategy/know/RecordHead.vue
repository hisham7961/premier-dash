<script setup>
/*
 * What a record is, how it stands, and what can be done with it: the leading piece of a record that is open. How it stands is a chip only
 * where it is not what most are; a confirmed one says so in the quiet line.
 */
import { computed, useSlots } from 'vue';
import SaidLines from '../SaidLines.vue';
import StandingChip from '../StandingChip.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    name: { type: String, required: true },
    about: { type: String, default: null },
    /** The state of the row: proposed, confirmed, refused, archived, superseded, withdrawn. */
    state: { type: String, required: true },
    stateName: { type: String, required: true },
    standing: { type: String, default: null },
    /** Why it was found. */
    why: { type: Array, default: () => [] },
    grips: { type: Object, default: null },
});
const { t } = useI18n();
const slots = useSlots();
const TONES = { proposed: 'warning', refused: 'neutral' };
const isPlain = computed(() => props.state === 'confirmed');
</script>

<template>
  <Tile rank="lead" :title="about ?? stateName" :wide="12" :grips="grips" class="what">
    <div class="what__says">
      <h3 :class="{ 'what__long': name.length > 60 }"><bdi>{{ isolateFigures(name) }}</bdi></h3>
      <div class="what__chips">
        <span v-if="isPlain">{{ stateName }}</span><StatusChip v-else :tone="TONES[state] ?? 'neutral'" :label="stateName" />
        <StandingChip v-if="standing" :standing="standing" />
        <slot name="chips" />
      </div>
      <SaidLines :said="why" :title="why.length > 0 ? t('strategy.know.record.why') : null" />
      <slot name="draw" />
    </div>
    <template v-if="slots.default" #foot><slot /></template>
  </Tile>
</template>

<style scoped>
.what__says { display: grid; justify-items: start; gap: var(--space-3); min-width: 0; margin-block: auto; }
.what h3 { margin: 0; max-width: 46rem; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.what h3.what__long { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); }
.what__chips { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-1); color: var(--text-2); }
</style>
