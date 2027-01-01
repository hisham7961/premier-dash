<script setup>
/*
 * What a provider asks before it can be read, in the order it is done there: the steps to the right, one under the other as the
 * provider's own pages go, and beside them which boxes are ticked, which never, and what asking costs.
 */
import { computed } from 'vue';
import CopyButton from '../../CopyButton.vue';
import FactList from '../../legal/FactList.vue';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../figureText.js';
import { sentencesIn } from '../../../lib/sentences.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    connector: { type: Object, required: true },
    /** What stands beside it in the same list, as FactList takes it. */
    besides: { type: Array, default: () => [] },
    /** Beside the form that asks for them what will be asked for is not said again. */
    withNeeds: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.center.provider.${key}`);
const connect = computed(() => props.connector.connect);
const steps = computed(() => sentencesIn(inLanguage(locale.value, connect.value.how, connect.value.how_ar) ?? ''));
const facts = computed(() => [
    { key: 'never', label: word('never'), value: inLanguage(locale.value, connect.value.wide, connect.value.wide_ar) ?? word('neverAll'), sentence: true },
    ...(props.withNeeds ? [{ key: 'needs', label: word('needs'), value: [...connect.value.settings, ...connect.value.secrets].map((one) => inLanguage(locale.value, one.name, one.name_ar)).join(locale.value === 'ar' ? '، ' : ', ') || null, sentence: true }] : []),
    ...props.besides,
]);
</script>

<template>
  <div class="asks">
    <div v-if="steps.length > 0 || connect.way_back" class="asks__way">
      <p v-if="steps.length > 0" class="asks__of">{{ word('how') }}</p>
      <ol v-if="steps.length > 1" class="way"><li v-for="one in steps" :key="one">{{ isolateFigures(one) }}</li></ol>
      <p v-else-if="steps.length > 0" class="way__one">{{ isolateFigures(steps[0]) }}</p>
      <div v-if="connect.way_back" class="back">
        <p>{{ t('enterprise.center.steps.wayBack') }}</p>
        <p class="back__at"><code dir="ltr">{{ connect.way_back }}</code><CopyButton :text="connect.way_back" :label="t('enterprise.center.copy')" :copied="t('enterprise.center.copied')" /></p>
      </div>
    </div>
    <div class="asks__says">
      <template v-if="connect.reads.length > 0">
        <p class="asks__of">{{ word('tick') }}</p>
        <ul class="ticks" lang="en"><li v-for="one in connect.reads" :key="one"><code dir="ltr">{{ one }}</code></li></ul>
      </template>
      <FactList :facts="facts" />
    </div>
  </div>
</template>

<style scoped>
.asks { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: var(--space-5) var(--space-6); font-size: var(--type-1); line-height: var(--leading-body); }
.asks p { margin: 0; }
.asks__way, .asks__says { display: grid; align-content: start; gap: var(--space-3); min-inline-size: 0; }
.asks .asks__of { font-size: var(--type-2); font-weight: var(--weight-name); }
.way { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; counter-reset: way; }
.way li { position: relative; padding-inline-start: var(--space-6); overflow-wrap: anywhere; counter-increment: way; }
.way li::before { content: counter(way); position: absolute; inset-block-start: 0; inset-inline-start: 0; display: grid; place-items: center; inline-size: 21px; block-size: 21px; font-size: var(--type-0); font-weight: var(--weight-name); border: 1px solid var(--border-control); border-radius: var(--corner-pill); }
.way li:not(:last-child)::after { content: ''; position: absolute; inset-block: 24px calc(-1 * var(--space-2)); inset-inline-start: 10px; inline-size: 1px; background: var(--border-control); }
.ticks { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.ticks li { padding: var(--space-1) var(--space-3); background: color-mix(in srgb, var(--text) 8%, transparent); border-radius: var(--corner-pill); }
.back { display: grid; gap: var(--space-2); padding: var(--space-3) var(--space-4); border: 1px solid var(--border-control); border-radius: var(--corner-small); }
.back__at { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
code { font-size: var(--type-1); overflow-wrap: anywhere; }
</style>
