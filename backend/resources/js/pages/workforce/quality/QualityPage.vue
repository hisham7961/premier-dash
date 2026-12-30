<script setup>
/* The quality of an office: what waits for somebody, how it was judged lately, which checks fail and what was found. */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import FigureStrip from '../../../components/FigureStrip.vue';
import LeadFigure from '../../../components/LeadFigure.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import ResourceState from '../../../components/ResourceState.vue';
import ReviewList from '../../../components/workforce/quality/ReviewList.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.overview.${key}`, values);
const quality = useWorkforceResource((ask) => ask('/quality'));
const now = computed(() => quality.data.value?.data ?? null);
const count = (value) => formatNumber(value, { locale: locale.value });
const counted = (key, value, over = {}) => ({ key, label: word(key), kind: 'count', metric: { state: 'ok', value: String(value) }, ...over });
const reviews = (query) => `/workforce/quality/reviews?${query}`;

const waiting = computed(() => [
    counted('mine', now.value.waiting.mine, { tone: 'warning', to: reviews('state=waiting&reviewer=me') }),
    counted('due', now.value.waiting.due, { to: reviews('state=waiting&kind=due') }),
    counted('sample', now.value.waiting.sample, { to: reviews('state=waiting&kind=sample') }),
    counted('thirdLook', now.value.waiting.third_look, { tone: 'warning', to: reviews('state=waiting&kind=third_look') }),
]);
const given = computed(() => [
    counted('accepted', now.value.given.accepted, { to: reviews('verdict=accepted') }), counted('returned', now.value.given.returned, { to: reviews('verdict=returned') }),
    counted('refused', now.value.given.refused, { tone: 'danger', to: reviews('verdict=refused') }), counted('cannotSay', now.value.given.cannot_say, { to: reviews('verdict=cannot_say') }),
]);
/** Nothing waits, was judged, checked or found: no result has come yet. */
const isBare = computed(() => now.value.waiting.all + now.value.given.all + now.value.checks.length + now.value.needs_a_look.length + issues.value.length === 0);
const checks = computed(() => now.value.checks.map((one) => ({ ...one, id: one.key })));
const failing = computed(() => checks.value.filter(({ failed }) => failed > 0).length);
const checkColumns = computed(() => [{ key: 'name', label: word('check') }, { key: 'failed', label: word('failed'), numeric: true, align: 'end' }, { key: 'made', label: word('made'), numeric: true, align: 'end' }]);
const issueColumns = computed(() => [{ key: 'issue', label: word('issue') }, { key: 'count', label: word('times'), numeric: true, align: 'end' }]);
const issues = computed(() => now.value.issues.map((one) => ({ ...one, id: one.code })));
const more = computed(() => now.value.waiting.all - now.value.needs_a_look.length);
</script>

<template>
  <WorkforcePage :title="t('workforce.quality.pages.quality')" :subtitle="word('subtitle')">
    <QualityTabs />
    <ResourceState :resource="quality" :rows="8">
      <NothingYet v-if="now && isBare" shape="columns" :text="word('noneGiven')" :means="`${word('noChecks')} ${word('nothingWaits')}. ${word('noPromise')}`"><OpenableLink to="/workforce/quality/rules">{{ t('workforce.quality.pages.rules') }}</OpenableLink></NothingYet>
      <div v-else-if="now" class="parts">
        <section class="lead" :aria-label="word('waiting')">
          <LeadFigure :label="word('waiting')" kind="count" :metric="now.waiting.all > 0 ? { state: 'ok', value: String(now.waiting.all) } : null" :statement="now.waiting.all > 0 ? null : word('nothingWaits')">
            <template v-if="now.waiting.oldest_at" #answer><p class="note">{{ isolateFigures(word('oldest', { when: formatDateTime(now.waiting.oldest_at, locale) })) }}</p></template>
          </LeadFigure>
          <FigureStrip v-if="now.waiting.all > 0" :figures="waiting" />
        </section>

        <WorkforceRegion v-if="now.needs_a_look.length > 0" :title="word('next')" :subtitle="word('nextOrder')">
          <ReviewList :reviews="now.needs_a_look" />
          <OpenableLink v-if="more > 0" class="more" :to="reviews('state=waiting')">{{ isolateFigures(tn('workforce.quality.overview.more', more)) }}</OpenableLink>
        </WorkforceRegion>

        <WorkforceRegion :title="word('given')" :subtitle="isolateFigures(word('inDays', { n: now.days }))" :is-empty="() => now.given.all === 0" :empty="word('noneGiven')">
          <FigureStrip :figures="given" />
          <p class="note">{{ isolateFigures(word('byWhom', { people: count(now.given.by_people), ai: count(now.given.by_ai) })) }}</p>
        </WorkforceRegion>

        <div class="pair">
          <WorkforceRegion :title="word('checks')" :subtitle="isolateFigures(tn('workforce.quality.overview.results', now.results, { days: now.days }))" :is-empty="() => checks.length === 0" :empty="word('noChecks')">
            <p v-if="failing === 0" class="note">{{ word('noneFailed') }}</p>
            <DataTable :columns="checkColumns" :rows="checks" :most="8">
              <template #cell-name="{ row }"><span class="named">{{ inLocale(row, 'name', locale) }}<small>{{ inLocale(row, 'how', locale) }}</small></span></template>
              <template #cell-failed="{ row }"><strong v-if="row.failed > 0">{{ count(row.failed) }}</strong><template v-else>{{ count(0) }}</template></template>
              <template #cell-made="{ row }">{{ count(row.made) }}</template>
            </DataTable>
          </WorkforceRegion>
          <WorkforceRegion :title="word('issues')" :subtitle="isolateFigures(word('inDays', { n: now.days }))" :is-empty="() => issues.length === 0" :empty="word('noIssues')">
            <DataTable :columns="issueColumns" :rows="issues" :most="8">
              <template #cell-issue="{ row }">{{ saidIn(row, locale) }}</template>
              <template #cell-count="{ row }">{{ count(row.count) }}</template>
            </DataTable>
          </WorkforceRegion>
        </div>
        <p class="note">{{ word('noPromise') }}</p>
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.lead { display: grid; gap: var(--space-3); }
.pair { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); align-items: start; gap: var(--space-5) var(--space-5); }
.note { margin: var(--space-2) 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.named { display: grid; }
.named small { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); white-space: normal; }
.more { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); }
@media (max-width: 980px) { .pair { grid-template-columns: minmax(0, 1fr); } }
</style>
