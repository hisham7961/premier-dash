<script setup>
/*
 * Whose account it is: the colleague who asked the adviser and confirmed it, in their own words, or what ended the last confirmation. Where
 * nobody has, what the reader can do about it, or why somebody else has to.
 */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ key, name, about, quote }` */
    rows: { type: Array, required: true },
    /** What to ask the adviser about besides, and why it is somebody else who confirms it. */
    besides: { type: Array, default: () => [] },
    note: { type: String, default: null },
    look: { type: Object, default: () => ({}) }, // rank, hue and grips of the piece
    wide: { type: Number, default: 12 },
    mayConfirm: { type: Boolean, default: false },
    mayTakeBack: { type: Boolean, default: false },
});
defineEmits(['confirm', 'take-back']);
const { t } = useI18n();
</script>

<template>
  <Tile v-bind="look" :title="t('legal.adviser.vouch.title')" :wide="wide">
    <div class="whose">
      <p v-if="rows.length === 0" class="whose__name">{{ t('legal.adviser.vouch.none') }}</p>
      <div v-for="row in rows" :key="row.key">
        <p class="whose__name">{{ isolateFigures(row.name) }}</p>
        <p v-for="line in row.about" :key="line">{{ isolateFigures(line) }}</p>
        <blockquote v-if="row.quote"><bdi>{{ row.quote }}</bdi></blockquote>
      </div>
      <p v-for="line in besides" :key="line">{{ line }}</p>
      <p v-if="note" class="whose__note">{{ note }}</p>
    </div>
    <template v-if="mayConfirm || mayTakeBack" #foot>
      <div class="whose__acts">
        <UiButton v-if="mayConfirm" :variant="look.rank === 'signal' ? 'primary' : 'secondary'" @click="$emit('confirm')">{{ t('legal.adviser.vouch.act') }}</UiButton>
        <UiButton v-if="mayTakeBack" size="sm" variant="ghost" @click="$emit('take-back')">{{ t('legal.adviser.vouch.takeBack') }}</UiButton>
      </div>
    </template>
  </Tile>
</template>

<style scoped>
.whose { display: grid; align-content: start; gap: var(--space-3); max-inline-size: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.whose p { margin: 0; }
.whose .whose__name { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.whose blockquote { margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-read); }
.whose__note { color: var(--text-2); }
.whose__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
