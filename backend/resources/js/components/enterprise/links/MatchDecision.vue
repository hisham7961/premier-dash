<script setup>
/*
 * The answer of one question beside its two sides: what a yes would move is read before it is given. Answered, it says which way
 * and where it can be taken back; whoever is not shown a side reads who has to answer.
 */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import WhatMoves from './WhatMoves.vue';
import { SURE } from '../../../lib/enterprise/things.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({ match: { type: Object, required: true }, way: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
defineEmits(['yes', 'no', 'another']);
const { t, locale } = useI18n();
const opens = useOpenable();
const leads = computed(() => opens(props.way));
const word = (key) => t(`enterprise.links.${key}`);
const say = (one) => sentenceOf(one, locale.value);
const isOpen = computed(() => props.match.state.key === 'proposed' && props.match.touches !== null);
</script>

<template>
  <Tile v-bind="onSignal(isOpen && match.may_decide)" class="answer" :title="isOpen ? word('pages.match') : say(match.state.title)" :wide="12" :grips="grips">
    <template v-if="isOpen">
      <StatusChip class="answer__sure" :label="say(match.sureness.title)" :tone="SURE[match.sureness.key]" />
      <h3>{{ word('moves.title') }}</h3>
      <WhatMoves :touches="match.touches" />
      <template v-if="match.may_decide">
        <div class="answer__acts">
          <UiButton variant="primary" @click="$emit('yes')">{{ word('yes') }}</UiButton>
          <UiButton variant="secondary" @click="$emit('no')">{{ word('no') }}</UiButton>
          <UiButton variant="ghost" @click="$emit('another')">{{ word('another') }}</UiButton>
        </div>
      </template>
      <p v-else>{{ word('mayNotDecide') }}</p>
    </template>
    <template v-else>
      <!-- Only an answer can be taken back: one that was undone, or that nobody gave, is its state and nothing more. -->
      <p v-if="['linked', 'rejected'].includes(match.state.key)">{{ word('takenBack') }}</p>
      <div v-if="leads" class="answer__acts"><UiButton :to="leads">{{ word('madeOf') }}</UiButton></div>
    </template>
  </Tile>
</template>

<style scoped>
.answer__sure { margin-block-start: var(--space-3); }
.answer h3 { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.answer p { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.answer__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-5); }
</style>
