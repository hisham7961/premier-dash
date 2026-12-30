<script setup>
/*
 * The rule as it reads while it is being written: what it decides, whom it reaches, what it gives and for which days, in words and not
 * in boxes, with the cases it has to pass. What is not said yet stands as an open line, and what is still needed is named under it, so
 * that nobody learns it from a refusal.
 */
import { isolateFigures } from '../../figureText.js';
import SaidConditions from './SaidConditions.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** Its name as it stands, or nothing. */
    name: { type: String, default: '' },
    decides: { type: String, default: '' },
    root: { type: Object, required: true },
    fields: { type: Array, required: true },
    operators: { type: Array, required: true },
    /** `[{ key, label, text }]` */
    gives: { type: Array, required: true },
    days: { type: Array, required: true },
    /** What each case expects: `yes`, `no` or `unknown`. */
    cases: { type: Array, required: true },
    lacking: { type: Array, required: true },
});
const { t } = useI18n();
</script>

<template>
  <div class="so-far">
    <p class="so-far__name" :class="{ 'is-open': !name }"><bdi>{{ name || t('legal.law.ruleName') }}</bdi></p>
    <p v-if="decides" class="so-far__decides">{{ decides }}</p>
    <section>
      <h3>{{ t('legal.law.asks') }}</h3>
      <p v-if="root.parts.length === 0">{{ t('legal.law.everybody') }}</p>
      <SaidConditions v-else :node="root" :fields="fields" :operators="operators" />
    </section>
    <section v-if="gives.length > 0">
      <h3>{{ t('legal.law.gives') }}</h3>
      <dl><div v-for="one in gives" :key="one.key"><dt>{{ one.label }}</dt><dd>{{ isolateFigures(one.text) }}</dd></div></dl>
    </section>
    <section v-if="days.length > 0">
      <h3>{{ t('legal.law.whichDays') }}</h3>
      <dl><div v-for="one in days" :key="one.key"><dt>{{ one.label }}</dt><dd>{{ isolateFigures(one.text) }}</dd></div></dl>
    </section>
    <section>
      <h3>{{ t('legal.law.itsCases') }}</h3>
      <ul v-if="cases.length > 0" class="so-far__cases"><li v-for="(one, at) in cases" :key="at" :class="`expects-${one}`">{{ t(`legal.law.expects.${one}`) }}</li></ul>
      <p v-else>{{ t('legal.law.noCases') }}</p>
    </section>
    <p v-for="line in lacking" :key="line" class="so-far__lacking">{{ isolateFigures(line) }}</p>
  </div>
</template>

<style scoped>
.so-far { display: grid; gap: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
p, dl, dd, h3, ul { margin: 0; padding: 0; list-style: none; }
.so-far__name { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.so-far__name.is-open { font-weight: var(--weight-text); color: var(--text-2); text-decoration: underline dashed var(--amber) 2px; text-underline-offset: 8px; }
.so-far__decides { margin-block-start: calc(-1 * var(--space-4)); color: var(--text-2); }
h3 { margin-block-end: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
dl { display: grid; gap: var(--space-1); }
dl div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); }
dt { color: var(--text-2); }
dd { font-weight: var(--weight-name); }
.so-far__cases { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.so-far__cases li { padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--up); }
.so-far__cases .expects-yes { color: var(--sky-on); background: var(--sky); }
.so-far__lacking { padding: var(--space-3) var(--space-4); border: 1.5px dashed var(--amber); border-radius: var(--corner-inner); }
</style>
