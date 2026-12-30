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
import PageComing from '../../components/layout/PageComing.vue';
import RecordState from '../../components/legal/RecordState.vue';
import ReviewStep from '../../components/legal/workspace/ReviewStep.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import Bars from '../../components/charts/Bars.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legalWorkspace as api } from '../../api/endpoints.js';
import { formatDateRange, formatDateTime, formatNumber } from '../../lib/format.js';
import { counted } from '../../lib/legalRisk.js';
import { said } from '../../lib/legalDuty.js';
import { useRecordResource, useRecordId } from '../../composables/useLegalScope.js';
import { useFollowing } from '../../composables/useBooks.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const id = useRecordId('review');

const record = useRecordResource((entity, signal) => api.review(entity, id.value, signal), () => id.value);
const review = computed(() => record.data.value?.data ?? null);
useFollowing(record, () => review.value?.is_over === false);

const words = (key, values) => t(`legal.workspace.review.${key}`, values);
const told = (one) => said(one, locale.value);
const time = (at) => (at ? formatDateTime(at, locale.value) : null);
const title = computed(() => (review.value === null ? words('plain') : words('title', { date: time(review.value.asked_at) })));

/** What it concludes, or how far it has come, or why it came to nothing. */
const lead = computed(() => {
    const { conclusion, is_over: over, state, why } = review.value;

    if (conclusion !== null) return { standing: told(conclusion), why: told(conclusion.about) };
    if (!over) return { standing: words('underWay'), why: words('underWayBody') };

    return { standing: told(state), why: told(why) };
});
const doubts = computed(() => (review.value.conclusion?.because ?? []).map(told));
const open = computed(() => (review.value.conclusion?.open ?? []).map((one, at) => ({ key: `${one.code}:${at}`, name: told(one), value: String(Math.max(1, one.count ?? 1)) }))
    .sort((a, b) => Number(b.value) - Number(a.value)));
/** How much it could not find out stands beside the conclusion; what that is, under it. */
const counts = computed(() => (doubts.value.length > 0 ? [{ key: 'because', label: words('because'), kind: 'count', metric: counted(doubts.value.length) }] : []));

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
    <RecordState :resource="record" :title="words('notHere')" :body="words('notHereBody')">
      <template #coming="{ state, closed, again }"><PageComing style="--coming-lead: 300px" :state="state" :told="closed" form="plain" @retry="again" /></template>
      <LeadArea :label="words('label')" :statement="lead.standing" :finding="lead.why" :facts="counts">
        <!-- What was found open, the most of one kind first. What was found once is as long as one. -->
        <template v-if="open.length > 0" #default>
          <h3 class="open">{{ words('open') }}</h3>
          <Bars :items="open" kind="number" hue="amber" :label="words('open')" bare :first="6" />
        </template>
      </LeadArea>
      <Sheet>
        <template #margin><FactList :facts="facts" /></template>
        <!-- What it could not find out, before the steps that ran into it. -->
        <SheetPart v-if="doubts.length > 0" :title="words('because')" :level="2"><ul class="lines"><li v-for="(one, at) in doubts" :key="at">{{ isolateFigures(one) }}</li></ul></SheetPart>
        <SheetPart :title="words('steps')" :level="2">
          <ol class="steps">
            <ReviewStep v-for="(step, at) in review.steps" :key="step.step" :step="step" :at="at + 1" :entity="review.legal_entity_id" :worded="review.with_words" />
          </ol>
        </SheetPart>
      </Sheet>
      <ListNotes :notes="[told(review.statement)]" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.lines { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.open { margin: 0 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
@media (min-width: 1100px) { .lines { max-width: none; columns: 2; column-gap: var(--space-7); display: block; } .lines li { break-inside: avoid; margin-block-end: var(--space-2); } }
.steps { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
</style>
