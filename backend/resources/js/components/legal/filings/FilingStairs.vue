<script setup>
/*
 * How far a filing has come, as five steps that rise to the authority's answer: a step that was taken is solid, the one it stands on is
 * hatched because it is not done, and those above it are only drawn round. One that was turned down is coral. Who took a step, and when,
 * stands under its name. `small` is the same as five marks, for a row of a register.
 */
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ key, at, said? }]` in order, `at` being `done`, `now`, `open` or `bad` (`stepsOf` in `lib/filings.js`). */
    steps: { type: Array, required: true },
    small: Boolean,
});

const { t } = useI18n();
</script>

<template>
  <span v-if="small" class="marks" aria-hidden="true"><i v-for="step in steps" :key="step.key" :class="`is-${step.at}`" /></span>
  <ol v-else class="stairs">
    <li v-for="(step, n) in steps" :key="step.key" :style="{ '--rise': n + 1 }">
      <svg v-if="step.at === 'now'" class="stairs__step" aria-hidden="true"><rect width="100%" height="100%" rx="12" fill="url(#hatch-sky)" /></svg>
      <i v-else class="stairs__step" :class="`is-${step.at}`" aria-hidden="true" />
      <b>{{ t(`legal.filing.steps.${step.key}`) }}</b> <span class="sr-only">{{ t(`legal.filing.steps.at.${step.at}`) }}</span> <small v-if="step.said"><bdi>{{ step.said }}</bdi></small>
    </li>
  </ol>
</template>

<style scoped>
.stairs { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.stairs li { display: grid; grid-template-rows: 132px auto 1fr; align-items: end; gap: var(--space-1); min-width: 0; }
.stairs__step { inline-size: 100%; block-size: calc(20px + var(--rise) * 22px); border-radius: var(--corner-small); }
.stairs b { align-self: start; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.stairs small { align-self: start; font-size: var(--type-0); color: var(--text-2); overflow-wrap: anywhere; }
.is-done { background: var(--sky-fill); }
.is-bad { background: var(--coral-fill); }
.is-open { box-shadow: inset 0 0 0 1.5px var(--line); }
.marks { display: inline-flex; gap: 3px; vertical-align: middle; }
.marks i { inline-size: 16px; block-size: 8px; border-radius: var(--corner-mark); }
.marks .is-open { box-shadow: inset 0 0 0 1.5px var(--hatch); }
.marks .is-now { box-shadow: inset 0 0 0 1.5px var(--sky); }
@media (max-width: 640px) { .stairs li { grid-template-rows: 96px auto 1fr; } .stairs__step { block-size: calc(16px + var(--rise) * 16px); } .stairs { gap: var(--space-1); font-size: var(--type-0); } }
</style>
