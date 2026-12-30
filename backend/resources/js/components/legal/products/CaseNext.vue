<script setup>
/*
 * What comes next in a case, beside where it stands: the authority whose day comes first, with the letter to it; where no rule asks for
 * one, the step the case can take. On lime where this reader can take it. A case that ended says how and when on teal.
 */
import { computed } from 'vue';
import DaysAway from '../DaysAway.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatChoice } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { amidLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** From `useCaseFollows()`. */
    follows: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
    /** `{ label, to: [names of the states it can go to], may }` */
    step: { type: Object, required: true },
    /** `{ how, why, when }` once it is over: how it ended, in whose words, and on which day where that is known. */
    ended: { type: Object, default: null },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['move']);
const { t, locale } = useI18n();
/** The states it can go to in one sentence, where only the first begins with a capital. */
const choice = computed(() => formatChoice(props.step.to.map((name, i) => (i === 0 ? name : amidLine(name))), locale.value));
const duty = computed(() => (props.ended ? null : props.follows.next.value));
</script>

<template>
  <Tile v-if="ended" hue="teal" :title="t('legal.products.follows.ended')" :grips="grips" :wide="12">
    <div class="next"><p class="next__what">{{ ended.how }}</p><p v-if="ended.why" class="next__why" dir="auto">{{ ended.why }}</p><p v-if="ended.when" class="next__foot">{{ ended.when }}</p></div>
  </Tile>
  <Tile v-else-if="duty" v-bind="onSignal(mayWrite)" :title="t('legal.products.follows.tell')" :grips="grips" :wide="12">
    <div class="next">
      <p v-if="duty.waits" class="next__what"><DaysAway class="next__days" :on="duty.waits" /></p>
      <p><OpenableName :to="duty.to" class="next__name">{{ duty.name }}</OpenableName></p>
      <p>{{ duty.toWhom }}</p>
      <p>{{ duty.by }}</p>
      <div v-if="mayWrite" class="next__foot"><UiButton variant="primary" :loading="follows.busy.value" :aria-label="t('legal.products.follows.prepareFor', { duty: duty.name })" @click="follows.write(duty.key)">{{ t('legal.products.follows.prepare') }}</UiButton></div>
    </div>
  </Tile>
  <Tile v-else-if="step.to.length > 0" v-bind="onSignal(step.may)" :title="t('legal.products.recalls.moveTo')" :grips="grips" :wide="12">
    <div class="next">
      <p class="next__what">{{ choice }}</p>
      <div v-if="step.may" class="next__foot"><UiButton variant="primary" @click="$emit('move')">{{ step.label }}</UiButton></div>
    </div>
  </Tile>
</template>

<style scoped>
.next { display: flex; flex: 1; flex-direction: column; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.next p { margin: 0; }
.next .next__what { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.next .next__days { font-size: inherit; font-weight: inherit; color: inherit; }
.next__name { font-size: var(--type-3); font-weight: var(--weight-name); color: inherit; text-underline-offset: 3px; }
.next .next__why { margin-block-start: var(--space-2); font-size: var(--type-2); white-space: pre-line; overflow-wrap: anywhere; }
.next .next__foot { margin-block-start: auto; padding-block-start: var(--space-4); }
</style>
