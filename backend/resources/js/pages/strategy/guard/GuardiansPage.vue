<script setup>
/* The guardians of a company: what is open, when each looked and looks again, and how the data stand they look at. */
import { computed } from 'vue';
import AlertBanner from '../../../components/AlertBanner.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FactList from '../../../components/legal/FactList.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenCounts from '../../../components/strategy/guard/OpenCounts.vue';
import PageSection from '../../../components/PageSection.vue';
import SeverityChip from '../../../components/strategy/SeverityChip.vue';
import SourceTable from '../../../components/strategy/guard/SourceTable.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { guardianAt, incidentAt, openOf, SEVERITIES, totalOf } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.guardians.${key}`, values);
const all = useStrategyResource((ask) => ask('/guard'));
const now = computed(() => all.data.value?.data ?? null);
const said = (one) => sentenceOf(one, locale.value);
const at = (value) => (value ? formatDateTime(value, locale.value) : null);

const late = computed(() => now.value.guardians.filter((one) => one.is_late).length);
const facts = computed(() => [
    { key: 'last', label: word('lastLook'), value: at(now.value.last_look_at) ?? word('never'), sentence: true },
    { key: 'data', label: word('dataAsOf'), value: at(now.value.data_as_of), sentence: true },
    { key: 'remedies', label: word('remedies'), value: formatNumber(now.value.remedies_going, { locale: locale.value }), to: '/strategy/remediation' },
]);
const nothing = computed(() => (now.value.last_look_at ? word('nothingOpen') : word('neverLooked')));

/** What somebody put off or muted is still there, and the gravest of it says how much that matters. */
const putOffOf = (some) => tn('strategy.guard.guardians.putOff', totalOf(some), { worst: t(`strategy.parts.severity.${openOf(some)[0].severity}`) });

const columns = computed(() => ['guardian', 'found', 'last', 'next'].map((key) => ({ key, label: word(key), primary: key === 'guardian', prose: key === 'guardian' })));
function nextOf(one) {
    if (!one.is_on) return null;
    if (one.is_waiting_to_look) return word('waiting');

    return one.heard_since ? word('heard') : at(one.next_look_at);
}
/** Whose finds are the gravest comes first, and among equals the order of the server stays. */
const gravest = (one) => (one.is_on && openOf(one.open).length > 0 ? SEVERITIES.indexOf(openOf(one.open)[0].severity) : SEVERITIES.length);
const rows = computed(() => [...now.value.guardians].sort((a, b) => gravest(a) - gravest(b)).map((one) => ({
    id: one.key, one, guardian: sentenceOf(one.name, locale.value), objective: sentenceOf(one.objective, locale.value),
    last: at(one.looked_at) ?? word('never'), ran: one.last_run && one.last_run.state !== 'done' ? sentenceOf(one.last_run.state_said, locale.value) : null, next: nextOf(one),
})));
const groups = computed(() => [
    { key: 'list', note: null, rows: rows.value.filter(({ one }) => !one.is_connected) },
    { key: 'connected', note: word('connectedNote'), rows: rows.value.filter(({ one }) => one.is_connected) },
].filter((group) => group.rows.length > 0));
</script>

<template>
  <StrategyPage :title="t('strategy.guard.pages.guardians')" :subtitle="word('subtitle')">
    <CenterRegion :title="word('now')" :resource="all" :rows="6">
      <div class="page">
      <AlertBanner v-if="!now.is_working" :body="word('paused')" />
      <AlertBanner v-if="late > 0" :title="tn('strategy.guard.guardians.late', late)" :body="word('lateBody')" />
      <div class="now">
        <div class="now__open">
          <h3>{{ word('open') }}</h3>
          <p v-if="totalOf(now.open) > 0" class="now__count">{{ formatNumber(totalOf(now.open), { locale }) }}</p>
          <p v-else class="now__none">{{ nothing }}</p>
          <OpenCounts :open="now.open" />
          <p v-if="totalOf(now.put_off) > 0" class="now__withheld">{{ putOffOf(now.put_off) }}</p>
          <p v-if="now.withheld > 0" class="now__withheld">{{ tn('strategy.guard.guardians.withheld', now.withheld) }}</p>
          <OpenableLink class="way" to="/strategy/incidents">{{ t('strategy.guard.pages.incidents') }}</OpenableLink>
        </div>
        <FactList :facts="facts" />
      </div>

      <PageSection v-if="now.begin_with?.length > 1 || now.begin_with?.[0]?.with.length > 0" :title="word('begin')" :subtitle="word('beginNote')">
        <ol class="begin">
          <li v-for="one in now.begin_with" :key="one.id">
            <OpenableLink class="way" :to="incidentAt(one.id)">{{ isolateFigures(said(one.title)) }}</OpenableLink><SeverityChip :severity="one.severity" />
            <p>{{ said(one.because_said) }}</p>
            <ul v-if="one.with.length > 0" :aria-label="word('with')"><li v-for="other in one.with" :key="other.id"><OpenableLink class="way" :to="incidentAt(other.id)">{{ isolateFigures(said(other.title)) }}</OpenableLink></li></ul>
          </li>
        </ol>
      </PageSection>

      <PageSection v-if="now.in_part?.length > 0" :title="word('inPart')" :subtitle="word('inPartNote')">
        <ul class="begin">
          <li v-for="one in now.in_part" :key="one.id"><strong>{{ isolateFigures(said(one.title)) }}</strong><SeverityChip :severity="one.severity" /><p>{{ isolateFigures(said(one.said)) }}</p><p>{{ said(one.guardian_name) }}</p></li>
        </ul>
      </PageSection>

      <PageSection v-for="group in groups" :key="group.key" framed :title="word(group.key)" :subtitle="group.note">
        <DataTable :columns="columns" :rows="group.rows" :row-to="(row) => guardianAt(row.id)">
          <template #cell-guardian="{ row }"><span class="who"><strong>{{ row.guardian }}</strong><span>{{ row.objective }}</span></span></template>
          <template #cell-found="{ row }">
            <OpenCounts v-if="totalOf(row.one.open) > 0" :open="row.one.open" :guardian="row.id" />
            <span v-else class="quiet">{{ word(row.one.looked_at ? 'nothing' : 'notKnown') }}</span>
            <span v-if="totalOf(row.one.put_off) > 0" class="quiet quiet--below">{{ putOffOf(row.one.put_off) }}</span>
          </template>
          <template #cell-last="{ row }"><span class="when">{{ row.last }}<span v-if="row.ran">{{ row.ran }}</span></span></template>
          <template #cell-next="{ row }">
            <StatusChip v-if="!row.one.is_on" tone="neutral" :label="word('off')" />
            <span v-else class="when" :class="{ 'when--said': row.one.is_waiting_to_look || row.one.heard_since }">{{ row.next }}<StatusChip v-if="row.one.is_late" tone="warning" :label="word('lateOne')" /></span>
          </template>
        </DataTable>
      </PageSection>

      <PageSection framed :title="word('sources')" :subtitle="word('sourcesNote')"><SourceTable :sources="now.sources" /></PageSection>
      </div>
    </CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.begin, .begin ul { margin: 0; padding: 0; list-style: none; }
.begin > li { padding: var(--space-3) 0; }
.begin > li + li { border-block-start: 1px solid var(--border); }
.begin > li > .way, .begin > li > strong { margin-inline-end: var(--space-2); }
.begin p { margin: var(--space-1) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.begin ul { padding-inline-start: var(--space-4); }
.page { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.now { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: var(--space-4) var(--space-6); align-items: start; }
.now h3 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.now__count { margin: var(--space-1) 0 var(--space-2); font-size: var(--type-5); line-height: var(--leading-tight); font-weight: 500; font-variant-numeric: tabular-nums; }
.now__none { margin: var(--space-1) 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; }
.now__withheld { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.when { white-space: nowrap; }
.who, .when { display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-1); }
.who span, .when span:not(.chip), .quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.quiet--below { display: block; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.when--said { white-space: normal; }
@media (max-width: 720px) { .now { grid-template-columns: 1fr; } }
</style>
