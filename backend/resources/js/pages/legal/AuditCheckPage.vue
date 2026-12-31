<script setup>
/*
 * One check: what it found in a company's books, what to do about it, how it looks, and the same
 * question asked about other days.
 */
import { computed } from 'vue';
import CheckAgain from '../../components/legal/audit/CheckAgain.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LastRun from '../../components/legal/audit/LastRun.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingFound from '../../components/legal/audit/NothingFound.vue';
import MoneyText from '../../components/MoneyText.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import RecordState from '../../components/legal/RecordState.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import { audit as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useBooksOf } from '../../composables/useBooks.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { inView } from '../../lib/share.js';
import { inLanguage, knownByNumber, recordName, saidByAll, SEVERITY_TONES } from '../../lib/legalAudit.js';

const STATES = ['open', 'explained', 'gone'];

const { t, locale } = useI18n();
const check = useRecordId('check');
const { companyId, address } = useBooksOf();

const { resource, meta, filters, rows, set } = useLegalList((entity, { state, year, page, per_page: perPage }, signal) => api.findings(entity, {
    company_id: companyId.value,
    check: check.value,
    state: STATES.includes(state) ? state : 'open',
    ...(year ? { from: `${year}-01-01`, to: `${year}-12-31` } : {}),
    page,
    per_page: perPage,
}, signal), ['state', 'year']);

const about = computed(() => meta.value?.check ?? null);
const company = computed(() => meta.value?.company ?? null);
const state = computed(() => (STATES.includes(filters.value.state) ? filters.value.state : 'open'));
const options = computed(() => STATES.map((value) => ({ value, label: t(`legal.audit.state.${value}`) })));
const words = (of, key) => inLanguage(locale.value, of?.[key], of?.[`${key}_ar`]);

const called = (row) => recordName(row, locale.value);
const said = (row) => words(row, 'note');

/* A row is told from the others by the record it names, and what was found stands under it, or once
   over all of them where it is the same. A finding about no record is told by what was found. */
const named = computed(() => rows.value.every((row) => called(row) !== null));
const months = computed(() => rows.value.every((row) => row.kind === 'month'));
const saidOnce = computed(() => (named.value ? saidByAll(rows.value, said) : null));

const naming = computed(() => {
    if (months.value) return 'legal.audit.col.month';

    return named.value ? 'legal.audit.finding.record' : 'legal.audit.finding.one';
});

/** How large an amount is, whichever way it runs. */
const sizeOf = (row) => (row.amount === null ? null : Math.abs(Number(row.amount)));
const amounts = computed(() => {
    const share = inView(rows.value, sizeOf, (row) => row.currency);

    return rows.value.filter((row) => share(row) !== null).map((row) => ({ id: row.id, share: share(row), row, said: called(row) ?? said(row) })).sort((a, b) => b.share - a.share);
});
/** How much of what the last run looked at is still open. Of a year the server sends both over the days of that year. */
const reach = computed(() => (state.value === 'open' && meta.value.looked_at?.examined > 0 ? Math.min(1, meta.value.total / meta.value.looked_at.examined) : null));

/** The day all of them in view were first found on, where it is one: said once over them and no column. */
const foundOnce = computed(() => saidByAll(rows.value, (row) => formatDate(row.first_seen_at, locale.value)));

const columns = computed(() => [
    { key: 'record', label: t(naming.value), primary: true, prose: true },
    ...(!months.value && rows.value.some((row) => row.date !== null) ? [{ key: 'date', label: t('legal.audit.col.date'), nowrap: true }] : []),
    ...(rows.value.some((row) => row.amount !== null) ? [{ key: 'amount', label: t('legal.audit.col.amount'), numeric: true, share: inView(rows.value, sizeOf, (row) => row.currency), hue: 'amber' }] : []),
    ...(foundOnce.value === null ? [{ key: 'first', label: t('legal.audit.col.firstFound'), nowrap: true }] : []),
]);

/* An account stands under every year it was found in, and its amount is that of the latest. */
const foundLater = computed(() => Boolean(filters.value.year) && rows.value.some((row) => (row.affected_periods.at(-1) ?? '') > `${filters.value.year}-12`));

const findingPage = (row) => ({ name: 'legal.audit.finding', params: { finding: row.id }, query: { ...address.value, company: company.value.id } });
</script>

<template>
  <LegalPage :title="words(about, 'title') ?? t('legal.audit.title')" whose :within="{ query: address }">
    <RecordState :resource="resource" :title="t('legal.audit.check.notHere')" :body="t('legal.audit.check.notHereBody')">
      <Gripping v-if="about" form="step" :wide="8" :reach="120" :rows="amounts.length > 1 || reach !== null ? [200, 170] : [140, 120]">
        <template #lead="{ grips }">
          <Tile rank="lead" :grips="grips" :title="t(`legal.audit.state.${state}`)">
            <p class="lead big">{{ formatNumber(meta.total, { locale }) }}</p>
            <p class="chips">
              <bdi>{{ company?.name }}</bdi>
              <StatusChip :tone="SEVERITY_TONES[about.severity]" :label="t(`legal.audit.severity.${about.severity}`)" />
              <StatusChip tone="neutral" :label="t(`legal.audit.confidence.${about.confidence}`)" />
            </p>
            <!-- The amounts of the findings in view, the largest as high as the drawing. -->
            <div v-if="amounts.length > 1" class="sizes push">
              <div class="amounts" aria-hidden="true" :style="{ inlineSize: `min(100%, ${amounts.length * 124}px)` }"><i v-for="one in amounts" :key="one.id" :title="one.said" :style="{ blockSize: `${Math.max(4, one.share * 100)}%` }" /></div>
              <p class="largest">
                <span>{{ t('legal.audit.check.largest') }}</span>
                <strong><MoneyText :value="amounts[0].row.amount" :currency="amounts[0].row.currency" :decimals="amounts[0].row.currency_decimals" /></strong>
              </p>
            </div>
            <template v-else-if="reach !== null">
              <!-- What the band is of: the open ones among all the last run looked at. -->
              <p class="reach__key push"><span><i class="is-open" aria-hidden="true" />{{ isolateFigures(`${formatNumber(meta.total, { locale })} ${t('legal.audit.state.open')}`) }}</span><span><i aria-hidden="true" />{{ isolateFigures(t('legal.audit.examined', { n: formatNumber(meta.looked_at.examined, { locale }) })) }}</span></p>
              <div class="reach" aria-hidden="true"><i :style="{ inlineSize: `${reach > 0 ? Math.max(1, reach * 100) : 0}%` }" /></div>
            </template>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile hue="sky" :grips="grips" :title="t('legal.audit.check.toDo')"><p class="todo">{{ isolateFigures(words(about, 'remediation')) }}</p></Tile>
        </template>
        <LastRun v-if="meta?.looked_at || !filters.year" :said="meta?.looked_at ?? null" />
      </Gripping>

      <Tile :title="t('legal.audit.found')">
        <NoteLine v-if="saidOnce" :notes="[isolateFigures(t('legal.audit.each', { said: saidOnce }))]" />
        <SegmentedTabs class="states" :model-value="state" :options="options" :aria-label="t('legal.audit.col.state')" @update:model-value="set({ state: $event === 'open' ? null : $event })" />
        <p v-if="filters.year" class="narrowed">
          {{ isolateFigures(t('legal.audit.check.year', { year: filters.year })) }}
          <button type="button" class="link" @click="set({ year: null })">{{ t('legal.audit.check.everyYear') }}</button>
          <span v-if="foundLater" class="narrowed__later">{{ t('legal.audit.check.foundLater') }}</span>
        </p>
        <NothingFound v-if="rows.length === 0" :text="t(`legal.audit.check.empty.${state}`)" />
        <DataTable v-else :columns="columns" :rows="rows" :row-to="findingPage">
          <template #cell-record="{ row }">
            <span class="one">
              <router-link :to="findingPage(row)" class="one__name" :class="{ mono: knownByNumber(row) }" @click.stop>
                <bdi>{{ called(row) ?? isolateFigures(said(row) ?? '—') }}</bdi>
              </router-link>
              <StatusChip v-if="row.new" tone="info" :label="t('legal.audit.state.new')" />
            </span>
            <span v-if="called(row) !== null && saidOnce === null && said(row)" class="one__said">{{ isolateFigures(said(row)) }}</span>
          </template>
          <template #cell-date="{ row }">{{ row.date === null ? '—' : formatDate(row.date, locale) }}</template>
          <template #cell-amount="{ row }"><MoneyText v-if="row.amount !== null" :value="row.amount" :currency="row.currency" :decimals="row.currency_decimals" /><template v-else>—</template></template>
          <template #cell-first="{ row }">{{ formatDate(row.first_seen_at, locale) }}</template>
        </DataTable>
        <NoteLine v-if="foundOnce" :notes="[isolateFigures(t('legal.frame.sameForAll', { name: t('legal.audit.col.firstFound'), value: foundOnce }))]" />
        <TablePager v-if="meta && meta.total > 0" class="pager" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
      </Tile>

      <CheckAgain v-if="company" :check="check" :company-id="company.id" />

      <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>
      <ExplainNotes :title="t('legal.audit.check.how')" :notes="[words(about, 'method'), words(meta, 'not_an_audit_opinion'), words(meta, 'source_is_read_only')]" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.lead { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.chips { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.push { margin-block-start: auto; }
/* The largest is as high as the drawing, and its amount stands beside it. */
.sizes { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-3) var(--space-5); padding-block-start: var(--space-4); }
.amounts { display: flex; align-items: flex-end; gap: var(--space-1); block-size: 134px; }
.largest { flex: 1 1 10rem; display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.largest strong { font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); color: var(--text); }
.amounts i { flex: 1; max-inline-size: 120px; border-radius: var(--corner-mark); background: var(--amber-fill); }
.reach { flex: 1 1 44px; min-block-size: 44px; max-block-size: 120px; overflow: hidden; border-radius: var(--corner-small); background: var(--sky-hue); }
.reach i { display: block; block-size: 100%; background: var(--amber-hue); }
.reach__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0 0 var(--space-2); padding-block-start: var(--space-4); font-size: var(--type-1); color: var(--text-2); }
.reach__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.reach__key i { inline-size: 10px; block-size: 10px; border-radius: 50%; background: var(--sky-hue); }
.reach__key i.is-open { background: var(--amber-hue); }
.todo { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.states { margin-block: var(--space-2) var(--space-3); }
.standing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.narrowed { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-1); color: var(--text-muted); background: var(--surface-sunken); }
.narrowed__later { display: block; margin-block-start: var(--space-1); }
.link { padding: 0; font: inherit; font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.one { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.one__name { font-weight: 500; color: var(--text); }
.one__name.mono { font-size: var(--type-1); }
.one__name:hover { color: var(--brand-ink); }
.one__said { display: block; font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.pager { padding-inline: var(--space-4); padding-block-end: var(--space-3); }
</style>
