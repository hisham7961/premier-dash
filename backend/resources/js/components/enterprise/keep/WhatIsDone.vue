<script setup>
/*
 * What people do when the thing is gone, made to be read in a fright: how soon work is to go on, the first three steps large with who does each and
 * by when, planted on the time they have, and then the others. Nothing here is started by the platform, and it says so at the foot.
 */
import { computed, ref } from 'vue';
import FirstHours from './FirstHours.vue';
import { directionOf } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useSpans } from './useSpans.js';
import { away, toward } from '../../../lib/pointed.js';

const props = defineProps({ /** The version that is shown, as the server sends it. */ version: { type: Object, required: true }, isTried: { type: Boolean, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const { span } = useSpans();
const near = ref(null);
const FIRST = 3;
const steps = computed(() => props.version.steps.map((step, at) => ({ ...step, at, n: formatNumber(at + 1, { locale: locale.value }) })));
const parts = computed(() => [{ key: 'first', steps: steps.value.slice(0, FIRST) }, { key: 'then', steps: steps.value.slice(FIRST) }].filter(({ steps: some }) => some.length > 0));
</script>

<template>
  <div class="done">
    <dl class="done__aims">
      <div><dt>{{ word('backWithinIs') }}</dt><dd :class="{ 'is-open': version.back_within_minutes === null }">{{ span(version.back_within_minutes) }}</dd></div>
      <div><dt>{{ word('losesIs') }}</dt><dd :class="{ 'is-open': version.loses_at_most_minutes === null }">{{ span(version.loses_at_most_minutes) }}</dd></div>
    </dl>
    <FirstHours v-model:near="near" class="done__hours" :steps="version.steps" :back="version.back_within_minutes" :is-tried="isTried" />
    <ol v-for="part in parts" :key="part.key" :class="`done__${part.key}`" :start="part.steps[0].at + 1" :style="{ '--n': part.steps.length }" v-on="away(() => { near = null; })">
      <li v-for="step in part.steps" :key="step.at" :class="{ 'is-far': near !== null && near !== step.at }" v-on="toward(() => { near = step.at; })">
        <b aria-hidden="true">{{ step.n }}</b>
        <div>
          <p class="done__text"><bdi :dir="directionOf(step.text, locale)">{{ step.text }}</bdi></p>
          <p v-if="step.who" class="done__who"><bdi>{{ step.who }}</bdi></p>
          <p v-if="step.within_minutes">{{ word('within', { span: span(step.within_minutes) }) }}</p>
        </div>
      </li>
    </ol>
    <p class="done__foot">{{ word('peopleDoIt') }}</p>
  </div>
</template>

<style scoped>
.done { display: flex; flex-direction: column; flex: 1; gap: var(--space-5); }
.done p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.done__aims { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-6); margin: 0; }
.done__aims dt { font-size: var(--type-1); color: var(--text-2); }
.done__aims dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.done__aims div:first-child dd { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.done__aims div dd.is-open { font-size: var(--type-4); font-weight: var(--weight-name); color: var(--text-2); }
.done ol { margin: 0; padding: 0; list-style: none; }
.done li { display: flex; gap: var(--space-3); }
.done li.is-far { --text: var(--text-2); --teal-ink: var(--text-2); }
.done li b { flex: none; font-weight: var(--weight-lead); line-height: var(--leading-head); font-variant-numeric: tabular-nums; color: var(--teal-ink); }
.done .done__text { color: var(--text); }
.done__first { display: grid; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); gap: var(--space-5); }
.done__first b { font-size: var(--type-5); }
.done__first .done__text { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.done__first .done__who { margin-block-start: var(--space-2); font-size: var(--type-2); color: var(--text); }
.done .done__then { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: var(--space-4) var(--space-5); padding-block-start: var(--space-4); border-block-start: 1px solid var(--border); }
.done__then b { font-size: var(--type-3); }
.done__then .done__text { font-size: var(--type-2); }
.done .done__foot { margin-block-start: auto; }
@media (max-width: 900px) {
    .done__first { grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
    .done__aims div:first-child dd { font-size: var(--type-5); }
    .done__aims { align-items: start; }
    .done__aims div { display: flex; flex-direction: column-reverse; gap: var(--space-1); }
}
</style>
