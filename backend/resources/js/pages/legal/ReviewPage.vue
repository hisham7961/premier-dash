<script setup>
/*
 * One review by the executives: what it concludes and why, what was found open, and then each step
 * with the figures it read and the rules it rests on.
 *
 * What could not be found out stands with the conclusion. A review that missed something is not to
 * be read as one that found nothing.
 */
import { computed } from 'vue';
import FactList from '../../components/legal/FactList.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import ReviewStep from '../../components/legal/workspace/ReviewStep.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import StateBlock from '../../components/StateBlock.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legalWorkspace as api } from '../../api/endpoints.js';
import { CONCLUSION_TONES, STATE_TONES } from '../../lib/executiveReviews.js';
import { formatDateRange, formatDateTime, formatNumber } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';
import { useEntityResource, useRecordId } from '../../composables/useLegalScope.js';
import { useFollowing } from '../../composables/useBooks.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const id = useRecordId('review');

const record = useEntityResource((entity, signal) => api.review(entity, id.value, signal), () => id.value);
const review = computed(() => record.data.value?.data ?? null);
useFollowing(record, () => review.value?.is_over === false);

const words = (key, values) => t(`legal.workspace.review.${key}`, values);
const told = (one) => said(one, locale.value);
const time = (at) => (at ? formatDateTime(at, locale.value) : null);
const title = computed(() => (review.value === null ? words('plain') : words('title', { date: time(review.value.asked_at) })));

/** What it concludes, or how far it has come, or why it came to nothing. */
const lead = computed(() => {
    const { conclusion, is_over: over, state, why } = review.value;

    if (conclusion !== null) return { standing: told(conclusion), tone: CONCLUSION_TONES[conclusion.code] ?? 'neutral', why: told(conclusion.about) };
    if (!over) return { standing: words('underWay'), tone: 'neutral', why: words('underWayBody') };

    return { standing: told(state), tone: STATE_TONES[state.code], why: told(why) };
});
const doubts = computed(() => (review.value.conclusion?.because ?? []).map(told));
const open = computed(() => (review.value.conclusion?.open ?? []).map((one) => (one.count > 1
    ? words('counted', { what: told(one), n: formatNumber(one.count, { locale: locale.value }) })
    : told(one))));

const facts = computed(() => {
    const { asked_at: asked, asked_by: by, cause, finished_at: ended, period, days_ahead: ahead, state } = review.value;

    return [
        { key: 'asked', label: words('asked'), value: time(asked), note: told(cause) },
        { key: 'by', label: words('by'), value: by },
        { key: 'ended', label: words('ended'), value: time(ended), note: told(state) },
        { key: 'period', label: words('period'), value: formatDateRange(period.from, period.to, locale.value) },
        { key: 'ahead', label: words('ahead'), value: tn('legal.workspace.review.days', ahead, { n: formatNumber(ahead, { locale: locale.value }) }), sentence: true },
    ];
});
</script>

<template>
  <LegalPage :title="isolateFigures(title)" whose>
    <StateBlock v-if="record.error.value?.status === 404" state="empty" :title="words('notHere')" :body="words('notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="6">
      <StandingLead :label="words('label')" v-bind="lead">
        <template #answer>
          <section v-if="doubts.length > 0" class="lead__part">
            <h3 class="lead__heading">{{ words('because') }}</h3>
            <ul class="lead__lines"><li v-for="(one, at) in doubts" :key="at">{{ isolateFigures(one) }}</li></ul>
          </section>
          <section v-if="open.length > 0" class="lead__part">
            <h3 class="lead__heading">{{ words('open') }}</h3>
            <ul class="lead__lines"><li v-for="(one, at) in open" :key="at">{{ isolateFigures(one) }}</li></ul>
          </section>
        </template>
        <FactList :facts="facts" />
      </StandingLead>

      <PageSection :title="words('steps')">
        <ol class="steps">
          <ReviewStep v-for="(step, at) in review.steps" :key="step.step" :step="step" :at="at + 1" :entity="review.legal_entity_id" :worded="review.with_words" />
        </ol>
      </PageSection>
      <ListNotes :notes="[told(review.statement)]" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.lead__part { margin-block-start: 14px; }
.lead__heading { margin: 0; font-size: 13.5px; font-weight: 600; line-height: 1.6; }
.lead__lines { display: grid; gap: 4px; margin: 4px 0 0; padding-inline-start: 1.1rem; max-width: 44rem; font-size: 14px; line-height: 1.7; }
.steps { margin: 0; padding: 0; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.steps > * + * { border-block-start: 1px solid var(--border); }
</style>
