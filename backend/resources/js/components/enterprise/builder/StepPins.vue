<script setup>
/*
 * The steps of a connector as the pins of a plug: each is full once nothing is missing in it, amber with its count while
 * something is, and an outline where it may stay empty. The one in hand stands out, and any of them is taken in hand by a press.
 */
import { sentenceOf } from '../../../lib/strategy/words.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ steps: { type: Array, required: true }, chosen: { type: String, default: null } });
defineEmits(['choose']);
const { t, tn, locale } = useI18n();
const word = (key) => t(`enterprise.builder.writing.${key}`);
const lookOf = (one) => (one.problems.length > 0 ? 'lacks' : one.is_optional && Object.keys(one.part).length === 0 ? 'open' : 'full');
const says = (one) => ({ lacks: () => tn('enterprise.builder.writing.wrong', one.problems.length), open: () => word('optional'), full: () => word('inOrder') })[lookOf(one)]();
</script>

<template>
  <nav class="pins" :aria-label="word('steps')">
    <button v-for="one in steps" :key="one.key" type="button" :class="['pin', `pin--${lookOf(one)}`]" :aria-current="one.key === chosen ? 'step' : undefined" :aria-description="lookOf(one) === 'open' ? undefined : says(one)" @click="$emit('choose', one.key)">
      <i aria-hidden="true">{{ lookOf(one) === 'lacks' ? formatNumber(one.problems.length, { locale }) : '' }}</i>
      <span class="pin__name">{{ sentenceOf(one.name, locale) }}</span>
      <span v-if="lookOf(one) === 'open'" class="pin__says">{{ says(one) }}</span>
    </button>
  </nav>
</template>

<style scoped>
.pins { display: grid; grid-template-columns: repeat(10, minmax(0, 1fr)); gap: var(--space-2); }
.pin { display: grid; align-content: start; gap: var(--space-2); min-inline-size: 0; padding: 0; font: inherit; font-size: var(--type-1); line-height: var(--leading-head); text-align: start; color: var(--text-2); background: none; border: 0; cursor: pointer; }
.pin i { display: grid; place-items: center; block-size: 84px; font-size: var(--type-4); font-style: normal; font-weight: var(--weight-figure); border-radius: var(--corner-small); transition: transform var(--time-quick); }
.pin--full i { background: var(--teal-hue); }
.pin--lacks i { color: var(--amber-on); background: var(--amber-hue); }
.pin--open i { border: 2px dashed color-mix(in srgb, var(--text) 34%, transparent); }
.pin:hover i { transform: translateY(-3px); }
.pin[aria-current] i { box-shadow: 0 0 0 3px var(--surface), 0 0 0 5px var(--text); }
.pin[aria-current] .pin__name { font-weight: var(--weight-lead); color: var(--text); }
.pin__name { font-weight: var(--weight-name); overflow-wrap: break-word; }
.pin__says { font-size: var(--type-0); color: var(--text-muted); }
@media (max-width: 1000px) { .pins { grid-template-columns: repeat(5, minmax(0, 1fr)); gap: var(--space-4) var(--space-2); } .pin i { block-size: 52px; } }
@media (max-width: 620px) { .pin { font-size: var(--type-0); } }
@media (prefers-reduced-motion: reduce) { .pin i { transition: none; } }
</style>
