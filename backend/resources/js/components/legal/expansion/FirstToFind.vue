<script setup>
/* What to find out first: the first thing the server puts under a place, with the way to write down what was found. */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { calledBy } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ id, name, name_ar, remarks }` of the advice. */
    place: { type: Object, required: true },
    mayRecord: Boolean,
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['record', 'all']);
const { t, locale } = useI18n();
const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
</script>

<template>
  <Tile v-bind="onSignal(mayRecord)" :title="t('legal.expansion.next.first')" :grips="grips" :wide="12">
    <div class="first">
      <p class="first__place"><bdi>{{ words(place, 'name') }}</bdi></p>
      <p class="first__says">{{ isolateFigures(words(place.remarks[0], 'statement')) }}</p>
      <div class="first__foot">
        <UiButton variant="ghost" @click="$emit('all')">{{ t('legal.expansion.next.all') }}</UiButton>
        <UiButton v-if="mayRecord" variant="primary" :aria-label="calledBy(t('legal.expansion.record'), words(place, 'name'))" @click="$emit('record')">{{ t('legal.expansion.record') }}</UiButton>
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.first { display: flex; flex: 1; flex-direction: column; gap: var(--space-2); line-height: var(--leading-body); }
.first p { margin: 0; }
.first .first__place { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.first .first__says { font-size: var(--type-1); overflow-wrap: anywhere; }
.first__foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-2); }
</style>
