<script setup>
/*
 * For one legal entity: what is met, on what evidence and how fresh that is, and what nobody knows.
 *
 * What is confirmed wrong stands above every figure and every filter. The share under it counts only
 * the duties accepted evidence shows were met, out of all those that apply.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import ConfirmedFindings from '../../components/legal/duty/ConfirmedFindings.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FigureValue from '../../components/FigureValue.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MissingPieces from '../../components/legal/duty/MissingPieces.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RestsOn from '../../components/legal/duty/RestsOn.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { duties as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useCompanyResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatDate, formatDateRange, formatList, formatNumber } from '../../lib/format.js';
import { counted, optionsOf, placeAndPeriod, reasonOf, said, STATUS_TONES, STATUSES } from '../../lib/legalDuty.js';

const { t, tn, locale } = useI18n();
const { entityId, choose } = useLegalEntity();

const NARROWS = ['status', 'topic', 'due'];
const list = useLegalList((entity, params, signal) => api.report(entity, params, signal), NARROWS, ['place', 'activity']);
const everyone = useCompanyResource((signal) => api.entities(signal));
const { filters, meta } = list;

/** What is true of the entity whatever the list is narrowed to stays on screen while it is. */
const report = shallowRef(null);
watch(list.resource.data, (answer) => { if (answer) report.value = answer.data; }, { immediate: true });
watch(entityId, () => { report.value = null; });

/* ── The share, and what it leaves out ─────────────────────────────────────────────────── */

const counts = computed(() => report.value.counts);
const method = computed(() => report.value.score.meta?.method ?? {});

const covers = computed(() => [
    counts.value.applicable > 0 && tn('legal.duty.metOf', counts.value.applicable, { met: formatNumber(counts.value.compliant, { locale: locale.value }) }),
    counts.value.not_applicable > 0 && tn('legal.duty.doesNotApply', counts.value.not_applicable),
    report.value.uncovered.subjects_uncovered > 0 && tn('legal.duty.noRuleFor', report.value.uncovered.subjects_uncovered),
    t('legal.duty.judgedOn', { date: formatDate(report.value.today, locale.value) }),
].filter(Boolean).map(isolateFigures));

const strip = computed(() => STATUSES.filter((status) => !['compliant', 'not_applicable'].includes(status)).map((status) => ({
    key: status,
    label: t(`legal.status.${status}`),
    metric: counted(counts.value[status]),
    kind: 'count',
    tone: { non_compliant: 'danger', at_risk: 'warning' }[status],
    to: counts.value[status] > 0 ? { ...list.address({ status, topic: undefined, due: undefined }), hash: '#duties' } : undefined,
})));

/* ── The duties ────────────────────────────────────────────────────────────────────────── */

const rows = computed(() => list.resource.data.value?.data.rows ?? []);
const total = computed(() => list.resource.data.value?.data.total ?? 0);

const columns = computed(() => [
    { key: 'title', label: t('legal.duty.duty'), primary: true, prose: true },
    { key: 'due_on', label: t('legal.duty.due'), nowrap: true },
    { key: 'status', label: t('legal.duty.statusLabel') },
    { key: 'rests_on', label: t('legal.duty.restsOn') },
    { key: 'owner', label: t('legal.duty.heldBy') },
]);

const menus = computed(() => [
    { key: 'status', label: t('legal.duty.statusLabel'), options: [{ value: '', label: t('legal.duty.anyStatus') }, ...optionsOf(STATUSES, t, 'legal.status')] },
    { key: 'topic', label: t('legal.duty.subject'), options: [{ value: '', label: t('legal.duty.anySubject') }, ...optionsOf(report.value.topics, t, 'legal.topic')] },
    {
        key: 'due', label: t('legal.duty.due'),
        options: [
            { value: '', label: t('legal.duty.anyDay') },
            { value: 'overdue', label: t('legal.duty.pastItsDay') },
            { value: 'soon', label: t('legal.duty.withinDays', { days: meta.value?.due_soon_days ?? 30 }) },
        ],
    },
]);

const addressOf = (row) => ({ name: 'legal.duty', params: { duty: row.id } });
const late = (row) => row.due_on !== null && row.due_on < report.value.today && !['compliant', 'not_applicable'].includes(row.status);
const where = (row) => placeAndPeriod(inLocale(row.jurisdiction, 'name', locale.value), row.period_key, { t, locale: locale.value });

/* ── Where no approved rule says anything ──────────────────────────────────────────────── */

/** One line a place, its subjects in a sentence, and the dates only where part of the year is covered. */
const uncovered = computed(() => report.value.uncovered.jurisdictions.map((place) => ({
    id: place.id,
    name: inLocale(place, 'name', locale.value),
    subjects: formatList(place.topics.map((gap) => (gap.why === 'part_of_the_year'
        ? t('legal.duty.partOfYear', { topic: t(`legal.topic.${gap.topic}`), periods: formatList(gap.periods.map(({ from, to }) => formatDateRange(from, to, locale.value)), locale.value) })
        : t(`legal.topic.${gap.topic}`))), locale.value),
})));

/* ── Every entity, what is confirmed wrong first ───────────────────────────────────────── */

/** An entity nothing was worked out for has no counts: a row of zeros would say that it owes nothing. */
const entities = computed(() => [...(everyone.data.value?.data.entities ?? [])]
    .sort((a, b) => b.confirmed - a.confirmed || b.counts.at_risk - a.counts.at_risk || b.counts.unknown - a.counts.unknown)
    .map((one) => {
        const known = (number) => (one.counts.total > 0 ? counted(number) : null);

        return { ...one, confirmed: known(one.confirmed), risky: known(one.counts.at_risk), unknown: known(one.counts.unknown), score: known(1) && one.score };
    }));

const entityColumns = computed(() => [
    { key: 'name', label: t('legal.duty.entity'), primary: true, prose: true },
    { key: 'confirmed', label: t('legal.duty.breaches'), numeric: true },
    { key: 'risky', label: t('legal.status.at_risk'), numeric: true },
    { key: 'unknown', label: t('legal.status.unknown'), numeric: true },
    { key: 'score', label: t('legal.duty.share'), numeric: true },
]);

const top = ref(null);
function open(id) {
    choose(id);
    top.value?.scrollIntoView?.({ block: 'start' });
}
</script>

<template>
  <LegalPage :title="t('legal.duty.title')" :subtitle="t('legal.duty.subtitle')" entity :follows="['place', 'activity']">
    <ResourceState v-if="report === null" :resource="list.resource" :rows="6" />
    <template v-else>
      <div ref="top" class="head">
        <ConfirmedFindings :findings="report.confirmed_critical" />

        <StateBlock v-if="counts.total === 0 && list.viewed.value" state="empty" :body="t('legal.view.nothing')" />
        <StateBlock v-else-if="counts.total === 0" state="unknown" :title="t('legal.duty.nothingYet')" :body="t('legal.duty.nothingYetBody')" />
        <template v-else>
          <LeadFigure :label="t('legal.duty.met')" :metric="report.score" kind="percent">
            <ul class="covers figures"><li v-for="line in covers" :key="line">{{ line }}</li></ul>
          </LeadFigure>
          <FigureStrip :figures="strip" />
        </template>
      </div>

      <PageSection v-if="counts.total > 0" id="duties" :title="t('legal.duty.list')">
        <template v-if="list.narrowed(NARROWS) > 0" #actions>
          <router-link :to="list.address(Object.fromEntries(NARROWS.map((name) => [name, undefined])))" class="clear">{{ t('legal.frame.clearFilters') }}</router-link>
        </template>
        <FilterBar class="menus">
          <UiField v-for="menu in menus" :key="menu.key" :label="menu.label" :for-id="`duties-${menu.key}`">
            <UiSelect :id="`duties-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="list.set({ [menu.key]: $event })" />
          </UiField>
        </FilterBar>
        <ResourceState :resource="list.resource">
          <StateBlock v-if="rows.length === 0" state="empty" :body="t('legal.duty.noneMatch')" :retryable="false" />
          <div v-else class="framed">
            <DataTable :columns="columns" :rows="rows" :row-to="addressOf">
              <template #cell-title="{ row }">
                <router-link :to="addressOf(row)" class="row__title" @click.stop>{{ said(row.title, locale) }}</router-link>
                <span class="row__under">{{ isolateFigures(where(row)) }}</span>
              </template>
              <template #cell-due_on="{ row }">
                <span v-if="row.due_on" class="row__cell">
                  <bdi>{{ formatDate(row.due_on, locale) }}</bdi>
                  <span v-if="late(row)" class="row__late">{{ t('legal.duty.passed') }}</span>
                </span>
                <span v-else class="row__quiet">{{ t('legal.duty.noDate') }}</span>
              </template>
              <template #cell-status="{ row }">
                <span class="row__cell">
                  <StatusChip :tone="STATUS_TONES[row.status]" :label="t(`legal.status.${row.status}`)" />
                  <span v-if="reasonOf(row, locale)" class="row__under row__why">{{ reasonOf(row, locale) }}</span>
                  <span v-if="row.override?.state === 'awaiting'" class="row__under row__why">{{ t('legal.duty.aRequest', { status: t(`legal.status.${row.override.status}`) }) }}</span>
                </span>
              </template>
              <template #cell-rests_on="{ row }"><RestsOn :duty="row" /></template>
              <template #cell-owner="{ value }">
                <bdi v-if="value">{{ value }}</bdi>
                <span v-else class="row__quiet">{{ t('legal.duty.nobody') }}</span>
              </template>
            </DataTable>
          </div>
          <p v-if="total > rows.length" class="more">{{ isolateFigures(t('legal.duty.firstOnly', { shown: rows.length, total })) }}</p>
        </ResourceState>
      </PageSection>

      <PageSection v-if="report.missing.items.length > 0" :title="t('legal.duty.missing')" :subtitle="t('legal.duty.missingIntro')">
        <MissingPieces :pieces="report.missing.items" />
      </PageSection>

      <PageSection v-if="uncovered.length > 0" :title="t('legal.duty.uncovered')" :subtitle="said(report.uncovered.note, locale)">
        <dl class="places">
          <div v-for="place in uncovered" :key="place.id" class="place">
            <dt>{{ place.name }}</dt>
            <dd>{{ isolateFigures(place.subjects) }}</dd>
          </div>
        </dl>
      </PageSection>

      <PageSection v-if="entities.length > 1" :title="t('legal.duty.entities')" framed>
        <DataTable :columns="entityColumns" :rows="entities">
          <template #cell-name="{ row }">
            <button v-if="row.id !== entityId" type="button" class="pick" @click="open(row.id)"><bdi>{{ inLocale(row, 'name', locale) }}</bdi></button>
            <bdi v-else class="picked">{{ inLocale(row, 'name', locale) }}</bdi>
            <span v-if="row.planned" class="row__under">{{ t('legal.duty.planned') }}</span>
          </template>
          <template #cell-confirmed="{ value }"><FigureValue v-if="value" :metric="value" kind="count" :class="{ bad: value.value > 0 }" /><template v-else>—</template></template>
          <template #cell-risky="{ value }"><FigureValue v-if="value" :metric="value" kind="count" /><template v-else>—</template></template>
          <template #cell-unknown="{ value }"><FigureValue v-if="value" :metric="value" kind="count" /><template v-else>—</template></template>
          <template #cell-score="{ value }">
            <FigureValue v-if="value" :metric="value" kind="percent" />
            <span v-else class="row__quiet">{{ t('legal.duty.nothingYet') }}</span>
          </template>
        </DataTable>
      </PageSection>

      <ExplainNotes :notes="[said(method.how_this_was_measured, locale), said(meta?.boundary, locale), ...(meta?.steps ?? []).map((step) => said(step, locale))]" />
    </template>
  </LegalPage>
</template>

<style scoped>
.head { display: grid; gap: 12px; }
.covers { margin: 0; padding: 0; list-style: none; }
.menus { max-width: 34rem; margin-block-end: 12px; }
.menus :deep(.filters__row > :first-child) { grid-column: auto; }
.clear { font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
.row__cell { display: inline-block; }
.row__title { font-weight: 600; color: var(--text); text-decoration: none; }
.row__title:hover { color: var(--brand-ink); text-decoration: underline; }
.row__under { display: block; margin-block-start: 2px; font-size: 12.5px; font-weight: 450; line-height: 1.6; color: var(--text-muted); }
.row__why { max-width: 20rem; white-space: normal; }
.row__late { display: block; font-size: 12.5px; font-weight: 600; color: var(--danger-text); }
.row__quiet { color: var(--text-muted); }
.more { margin: 8px 0 0; font-size: 13px; color: var(--text-muted); }
.places {
    margin: 0;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.place { display: grid; gap: 2px 20px; padding: 12px 16px; font-size: 14px; line-height: 1.8; }
.place + .place { border-block-start: 1px solid var(--border); }
.place dt { font-weight: 600; color: var(--text); }
.place dd { margin: 0; color: var(--text-muted); }
.pick {
    padding: 0;
    font: inherit;
    font-weight: 600;
    color: var(--text);
    text-align: start;
    background: none;
    border: 0;
    cursor: pointer;
}
.pick:hover { color: var(--brand-ink); text-decoration: underline; }
.picked { font-weight: 600; color: var(--text-muted); }
.bad { font-weight: 700; color: var(--danger-text); }
@media (min-width: 720px) {
    .place { grid-template-columns: 11rem minmax(0, 1fr); }
}
@media (max-width: 640px) {
    .row__cell { text-align: end; }
}
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
}
</style>
