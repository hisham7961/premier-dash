<script setup>
/*
 * A finished result: what it is, who made it and when, how much of what it needed was there, what stayed
 * unknown, what a review said, and what it rests on: folded where there is something, one line where there is
 * nothing. The result itself opens on its own page.
 */
import { computed } from 'vue';
import CoverageNote from '../../strategy/CoverageNote.vue';
import EvidenceList from '../../strategy/EvidenceList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import GapsNote from '../../strategy/GapsNote.vue';
import OpenableName from '../../OpenableName.vue';
import ReviewNote from './ReviewNote.vue';
import SinceWhen from './SinceWhen.vue';
import WhoLine from './WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /**
     * `{ title, title_ar, summary, summary_ar, by, made_at, version, coverage, unknown, review, evidence, to }`.
     * `coverage` is a percentage or null, `unknown` sentences of the server, `evidence` `{ rows, withheld }`.
     */
    result: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const summary = computed(() => inLocale(props.result, 'summary', locale.value));
const count = computed(() => props.result.evidence?.rows?.length ?? 0);
</script>

<template>
  <article class="result">
    <header class="result__head">
      <h3><OpenableName :to="result.to ?? null"><bdi>{{ inLocale(result, 'title', locale) }}</bdi></OpenableName></h3>
      <p class="result__when"><span v-if="result.version">{{ isolateFigures(t('workforce.parts.result.version', { n: result.version })) }}</span><SinceWhen :on="result.made_at ?? null" /></p>
    </header>
    <WhoLine :who="result.by ?? null" :size="32" />
    <p v-if="summary" class="result__says" dir="auto">{{ isolateFigures(summary) }}</p>
    <CoverageNote :percent="result.coverage ?? null" />
    <GapsNote v-if="result.unknown?.length" :gaps="result.unknown" />
    <ReviewNote :review="result.review ?? null" />
    <FoldedPart v-if="count > 0" :label="tn('workforce.parts.result.evidence', count)"><EvidenceList :evidence="result.evidence" /></FoldedPart>
    <EvidenceList v-else-if="result.evidence" :evidence="result.evidence" />
    <div v-if="$slots.acts" class="result__acts"><slot name="acts" /></div>
  </article>
</template>

<style scoped>
.result { display: grid; gap: var(--space-3); align-content: start; padding: var(--space-5); background: var(--tile); border-radius: var(--corner-tile); }
.result > * { min-width: 0; }
.result__head h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.result__when { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.result__says { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.result__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
