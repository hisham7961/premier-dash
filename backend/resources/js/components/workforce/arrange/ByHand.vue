<script setup>
/*
 * Whether somebody keeps the office, a floor or a room by hand, or the office goes on arranging it by itself, in words,
 * and the way from one to the other. What cannot be given back says why, here and not after it was tried.
 */
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `office`, `floor` or `room`. */
    what: { type: String, required: true },
    hand: { type: Boolean, default: false },
    /** It has a set or rooms the office can lay by itself. */
    mayGoByItself: { type: Boolean, default: true },
    busy: { type: Boolean, default: false },
    /** What it is called, for a button among others like it. */
    name: { type: String, default: null },
    short: { type: Boolean, default: false },
});
defineEmits(['keep', 'giveBack']);

const { t } = useI18n();
const word = (key) => t(`workforce.arrange.hand.${key}`);
</script>

<template>
  <div class="hand" :class="{ 'hand--short': short }">
    <p><strong>{{ word(hand ? 'byHand' : 'byItself') }}</strong><span v-if="!short || (hand && !mayGoByItself)">{{ word(hand && !mayGoByItself ? `${what}Own` : `${what}${hand ? 'Hand' : 'Itself'}`) }}</span></p>
    <UiButton v-if="!hand" size="sm" :loading="busy" :aria-label="name ? `${word('keep')}: ${name}` : null" @click="$emit('keep')">{{ word('keep') }}</UiButton>
    <UiButton v-else-if="mayGoByItself" size="sm" :loading="busy" :aria-label="name ? `${word('giveBack')}: ${name}` : null" @click="$emit('giveBack')">{{ word('giveBack') }}</UiButton>
  </div>
</template>

<style scoped>
.hand { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-3); padding: var(--space-3) var(--space-3); border: 1px solid var(--border); border-radius: var(--radius-sm); }
.hand p { flex: 1 1 170px; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.hand strong { display: block; font-size: var(--type-1); font-weight: var(--weight-figure); color: var(--text); }
.hand--short { flex: none; padding: 0; border: 0; }
.hand--short p { flex: 0 1 auto; }
</style>
