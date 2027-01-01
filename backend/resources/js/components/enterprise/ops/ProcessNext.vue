<script setup>
/*
 * What a process waits for, beside the way it is meant to go: the yes of a second person, for what is agreed or for a target; that something is
 * agreed at all; or a thought nobody has tried yet. On lime for whoever may take that step, on graphite for everybody else.
 */
import { computed } from 'vue';
import ApprovalsLink from '../ApprovalsLink.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useProcessWords } from '../../../lib/enterprise/processes.js';

const props = defineProps({
    process: { type: Object, required: true },
    /** What it waits for: `{ kind: 'version' | 'target' | 'agree' | 'thought', one }`. */
    next: { type: Object, required: true },
    may: { type: Boolean, default: false },
    /** Nothing at all was written of it, so what begins each of its parts stands here. */
    isUnwritten: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['agree', 'aim', 'think', 'tested']);
const { word, signedAs, day } = useProcessWords();
const way = useApprovalsWay();
const waits = computed(() => ['version', 'target'].includes(props.next.kind));
const look = computed(() => onSignal(waits.value ? way.value !== null : props.may));
const TITLES = { version: 'changeWaits', target: 'targetWaits', agree: 'begins', thought: 'untried' };
</script>

<template>
  <Tile v-bind="look" class="next" :title="word(TITLES[next.kind])" :wide="12" :grips="grips">
    <template v-if="next.kind === 'version'">
      <p class="next__says" dir="auto">{{ next.one.why }}</p>
      <p>{{ isolateFigures(signedAs(next.one)) }}</p>
      <p>{{ word('waitsFor') }}</p>
      <div class="next__acts"><ApprovalsLink act /></div>
    </template>
    <template v-else-if="next.kind === 'target'">
      <p class="next__says">{{ isolateFigures(next.one.says) }}</p>
      <p class="next__why" dir="auto">{{ next.one.why }}</p>
      <p>{{ word('waitsFor') }}</p>
      <div class="next__acts"><ApprovalsLink act /></div>
    </template>
    <template v-else-if="next.kind === 'thought'">
      <p class="next__says" dir="auto">{{ next.one.thought }}</p>
      <p>{{ word('think.triedBy', { test: next.one.test }) }}</p>
      <p>{{ isolateFigures(word('proposedBy', { by: next.one.said_by ?? word('somebody'), day: day(next.one.said_at) })) }}</p>
      <div v-if="may" class="next__acts"><UiButton variant="primary" @click="$emit('tested', next.one)">{{ word('tested.act') }}</UiButton></div>
    </template>
    <template v-else>
      <p class="next__says">{{ word('nothingAgreed') }}</p>
      <p>{{ isUnwritten ? word('unwritten') : word(process.is_told ? 'toldSay' : 'recordsSay') }}</p>
      <div v-if="may" class="next__acts">
        <UiButton variant="primary" @click="$emit('agree')">{{ word('agree.act') }}</UiButton>
        <template v-if="isUnwritten"><UiButton variant="secondary" @click="$emit('aim')">{{ word('aim.act') }}</UiButton><UiButton variant="secondary" @click="$emit('think')">{{ word('think.act') }}</UiButton></template>
      </div>
      <p v-else>{{ word('whoWrites') }}</p>
    </template>
  </Tile>
</template>

<style scoped>
.next p { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.next .next__says { margin-block: var(--space-4) var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.next .next__why { font-size: var(--type-2); }
.next__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
</style>
