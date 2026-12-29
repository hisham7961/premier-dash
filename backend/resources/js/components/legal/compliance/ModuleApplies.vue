<script setup>
/*
 * Whether one duty reaches this entity: the answer as the largest word, then the sentence that decided it. It stands on the
 * leading piece of the area's page and draws no ground of its own. Where nobody knows, the word stands beside a hatched mark.
 *
 * Country by country and activity by activity is behind a disclosure: a reader wants the answer
 * first, and whoever doubts it wants every line.
 */
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';
import { appliesWord, said, sharedReasons, together } from '../../../lib/compliance.js';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({
    module: { type: Object, required: true },
    /** The company does not exist yet, so what "applies" is what would. */
    planned: { type: Boolean, default: false },
    /** Another matter leads the page: the answer is then a name in one line, on the page's own ground. */
    beside: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const state = computed(() => props.module.applicability.state);
const lines = computed(() => props.module.applicability_lines);
/** Where each market has a line of its own on the page, what is not covered is said there. */
const uncovered = computed(() => (props.module.follows_the_market ? [] : props.module.coverage.filter((one) => one.state !== 'covered')));

const why = (line) => said(line, locale.value, 'basis');
const shared = computed(() => sharedReasons(lines.value, why));
const place = (line) => together([said(line, locale.value, 'jurisdiction'), said(line, locale.value, 'activity')], locale.value);
</script>

<template>
  <section class="applies" :class="{ 'applies--beside': beside }" :aria-label="beside ? t('legal.compliance.appliesHere') : null">
    <div class="applies__answer">
      <h2 v-if="beside" class="applies__asks">{{ t('legal.compliance.appliesHere') }}</h2>
      <p class="applies__word"><i v-if="state === 'unknown'" class="hatched" aria-hidden="true" />{{ t(appliesWord(state, planned)) }}</p>
      <p class="applies__why">{{ said(module.applicability, locale, 'basis') }}</p>
    </div>
    <p v-if="module.external_source_state" class="applies__source">{{ said(module.external_source_state, locale, 'detail') }}</p>
    <details v-if="lines.length > 0 || uncovered.length > 0" class="applies__lines">
      <summary>{{ t('legal.compliance.byCountry') }}</summary>
      <ul>
        <li v-for="line in lines" :key="`${line.jurisdiction_id}:${line.activity_code}`">
          <span class="applies__place">{{ place(line) }}</span>
          <span>{{ t(appliesWord(line.state, planned)) }}</span>
          <span v-if="!shared.has(why(line))" class="applies__basis">{{ why(line) }}</span>
        </li>
      </ul>
      <p v-for="reason in shared" :key="reason" class="applies__basis">{{ reason }}</p>
      <p v-for="one in uncovered" :key="one.jurisdiction.id" class="applies__basis">
        {{ isolateFigures(t(`legal.compliance.coverage.${one.state}`, { place: said(one.jurisdiction, locale, 'name'), drafts: one.drafts })) }}
      </p>
    </details>
  </section>
</template>

<style scoped>
.applies { min-inline-size: 0; }
.applies__answer { display: grid; gap: var(--space-2); }
.applies__word { display: flex; align-items: center; gap: var(--space-3); margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.applies__word i { flex: none; inline-size: var(--space-5); block-size: var(--space-5); border-radius: var(--corner-mark); }
.applies__why { margin: 0; max-inline-size: 46rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.applies__source { margin: var(--space-2) 0 0; max-inline-size: 50rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.applies__lines { margin-block-start: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.applies__lines summary { width: fit-content; padding-block: var(--space-1); cursor: pointer; }
.applies__lines ul { margin: 0; padding: 0; list-style: none; border-block-start: 1px solid var(--line); }
.applies__lines li { display: grid; gap: 0 var(--space-4); padding: var(--space-2) 0; border-block-end: 1px solid var(--line); color: var(--text); }
.applies__place { font-weight: var(--weight-name); }
.applies__basis { margin: var(--space-2) 0 0; line-height: var(--leading-body); color: var(--text-2); }
.applies__lines li .applies__basis { margin: 0; }
/* Beside another matter: the question, the answer and why, in one line. */
.applies--beside { padding: var(--space-3) var(--space-1); }
.applies__asks { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text-2); }
.applies--beside .applies__word { gap: var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); }
.applies--beside .applies__word i { inline-size: var(--space-4); block-size: var(--space-4); }
.applies--beside .applies__why { font-size: var(--type-1); }
@media (min-width: 900px) { .applies--beside .applies__answer { grid-template-columns: auto auto minmax(0, 1fr); align-items: baseline; gap: var(--space-1) var(--space-4); } }
@media (min-width: 760px) { .applies__lines li { grid-template-columns: 16rem 9rem minmax(0, 1fr); } }
</style>
