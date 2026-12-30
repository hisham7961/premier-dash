<script setup>
/*
 * How many of all rights in the center are sensitive, as a figure and one length, and the press that shows them alone. Who holds
 * them is drawn beside it.
 */
import BigFigure from '../opening/BigFigure.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ count: { type: Number, required: true }, of: { type: Number, required: true }, alone: { type: Boolean, default: false }, grips: { type: Object, default: undefined } });
defineEmits(['narrow']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.holders.${key}`, values);
</script>

<template>
  <Tile hue="amber" :title="word('sensitiveRights')" :wide="12" :grips="grips">
    <p class="count"><BigFigure class="big" :metric="{ state: 'ok', value: count }" kind="count" /> <span>{{ isolateFigures(word('ofRights', { n: formatNumber(of, { locale }) })) }}</span></p>
    <template v-if="count > 0">
      <span class="length" aria-hidden="true"><i :style="{ inlineSize: `${(count / of) * 100}%` }" /></span>
      <UiButton class="show" size="sm" variant="primary" :aria-pressed="alone" @click="$emit('narrow')">{{ word(alone ? 'showAll' : 'showThem') }}</UiButton>
    </template>
  </Tile>
</template>

<style scoped>
.count { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-2); }
.count :deep(.big) { font-size: var(--type-7); }
.length { display: block; block-size: 24px; margin-block: auto; overflow: hidden; background: color-mix(in srgb, currentcolor 18%, transparent); border-radius: var(--corner-pill); }
.length i { display: block; block-size: 100%; background: currentcolor; border-radius: inherit; }
.show { align-self: start; justify-self: start; margin-block-start: var(--space-3); }
</style>
