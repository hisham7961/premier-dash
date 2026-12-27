<script setup>
/*
 * One transfer pricing file: the argument, what was priced, the rules it answers to, and how far it
 * is from being approved.
 *
 * It explains a price that is already in the books. When the books move after it was drawn up it says
 * so, and it is not approved as it stands.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalStep from '../../components/legal/ApprovalStep.vue';
import BoxedRegion from '../../components/legal/BoxedRegion.vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { usePricingActs } from '../../components/legal/crossBorder/usePricingActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { PRICING_TONES, asFigure, measured } from '../../lib/crossBorder.js';
import { formatDate, formatDateRange, formatNumber } from '../../lib/format.js';

const route = useRoute();
const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('tax.prepare_calculations'));
const maySave = computed(() => auth.can('reports.export') && auth.can('finance.view'));
const word = (key, values) => t(`legal.crossBorder.pricing.${key}`, values);

const id = computed(() => Number(route.params.id));
const { entityId } = useLegalEntity();
const resource = useEntityResource((entity, signal) => api.workpaper(entity, id.value, signal), () => id.value);
const paper = computed(() => resource.data.value?.data ?? null);

const dialog = useDialog(() => resource.load());
const acts = usePricingActs(dialog, entityId);

const category = computed(() => word(`category.${paper.value.category}`));
const title = computed(() => (paper.value
    ? word('titled', { what: category.value, who: asWritten(paper.value.party?.name ?? t('legal.crossBorder.party.withheld')) })
    : t('legal.crossBorder.tabs.pricing')));

const signed = computed(() => {
    const { approved_by: approvedBy, approved_at: approvedAt, drafted_by: draftedBy, drafted_at: draftedAt, version } = paper.value;
    const by = approvedBy
        ? word('approvedBy', { who: asWritten(approvedBy), on: formatDate(approvedAt, locale.value) })
        : word('draftedBy', { who: asWritten(draftedBy), on: formatDate(draftedAt, locale.value) });

    return `${word('version', { n: formatNumber(version, { locale: locale.value }) })}. ${by}`;
});
const notes = computed(() => [
    paper.value.has_drifted ? word('drifted') : null,
    paper.value.state === 'draft' && paper.value.rules.length === 0 ? word('noRules') : null,
    inLocale(resource.data.value.meta, 'note', locale.value),
].filter(Boolean));

const facts = computed(() => [
    // An agreement whose name this reader is not told is said by its kind, which is what the file is filed under.
    { key: 'about', label: word('about'), value: paper.value.arrangement ? paper.value.arrangement.title ?? category.value : word('onDealings') },
    { key: 'period', label: word('period'), value: formatDateRange(paper.value.period_from, paper.value.period_to, locale.value) },
]);

const stated = (value) => value ?? word('notStated');
const range = computed(() => (paper.value.range_low === null || paper.value.range_high === null ? null : word('rangeText', {
    low: measured(paper.value.range_low, paper.value.range_unit), high: measured(paper.value.range_high, paper.value.range_unit),
})));
const argument = computed(() => [
    { key: 'method', label: word('methodLabel'), value: stated(paper.value.method && word(`method.${paper.value.method}`)), note: paper.value.method_reason && asWritten(paper.value.method_reason) },
    { key: 'tested', label: word('testedLabel'), value: stated(paper.value.tested_party && word(`tested.${paper.value.tested_party}`)) },
    { key: 'benchmark', label: word('benchmark'), value: stated(paper.value.benchmark_source), note: paper.value.benchmark_document && (paper.value.benchmark_document.masked ? t('legal.shared.withheld') : asWritten(inLocale(paper.value.benchmark_document, 'title', locale.value))) },
    { key: 'range', label: word('range'), value: stated(range.value), sentence: true },
    { key: 'result', label: word('result'), value: stated(measured(paper.value.tested_result, paper.value.range_unit)) },
    { key: 'conclusion', label: word('conclusion'), value: stated(paper.value.conclusion) },
]);

const columns = computed(() => [
    { key: 'name', label: t('legal.crossBorder.supply.document'), primary: true },
    { key: 'on', label: t('legal.shared.date'), nowrap: true },
    { key: 'flow', label: word('movement') },
    ...(paper.value.transactions.some((row) => row.amount) ? [{ key: 'amount', label: t('legal.crossBorder.supply.amount'), numeric: true, nowrap: true }] : []),
]);
/* What was worked out has no name of its own: its movement says what it is. */
const priced = computed(() => paper.value.transactions.map((row, index) => ({ ...row, key: `${row.what}-${row.id}-${index}` })));
const totals = computed(() => (paper.value.totals ?? []).map((row) => ({
    key: `${row.flow}-${row.currency}`,
    label: t(`legal.crossBorder.flow.${row.flow}`),
    value: tn('legal.crossBorder.ledger.is', row.count),
    amount: row.amount,
})));
const below = computed(() => [
    paper.value.transactions_left_out > 0 ? tn('legal.crossBorder.pricing.leftOut', paper.value.transactions_left_out) : null,
    paper.value.amounts_withheld ? t('legal.shared.amountsWithheld') : null,
    paper.value.estimates_withheld ? t('legal.shared.estimatesWithheld') : null,
].filter(Boolean));
</script>

<template>
  <LegalPage :title="title" :subtitle="word('oneSubtitle')" entity>
    <template v-if="paper" #actions>
      <UiButton v-if="mayWrite && paper.state !== 'superseded'" size="sm" @click="acts.change(paper)">{{ word('change') }}</UiButton>
      <UiButton v-if="maySave" size="sm" @click="acts.save(paper)">{{ word('file') }}</UiButton>
    </template>
    <CrossBorderTabs />

    <RecordState :resource="resource" :title="word('missingTitle')" :body="word('missingBody')">
      <StandingLead :label="t('legal.shared.standing')" :standing="word(`state.${paper.state}`)" :tone="PRICING_TONES[paper.state]" :why="signed" :notes="notes">
        <FactList :facts="facts" />
        <template #answer>
          <div v-if="paper.state === 'draft'" class="step">
            <ApprovalStep :approval="paper.approval" :may="paper.approval ? auth.can('tax.review_calculations') : mayWrite" :action="word('approve')" @ask="acts.ask(paper)" @carry-out="acts.approve(paper)" />
          </div>
        </template>
      </StandingLead>

      <PageSection :title="word('argument')">
        <BoxedRegion><FactList :facts="argument" /></BoxedRegion>
      </PageSection>

      <PageSection :title="word('transactions')" :framed="priced.length > 0">
        <template v-if="priced.length > 0">
          <DataTable :columns="columns" :rows="priced" row-key="key">
            <template #cell-name="{ row }">
              <router-link v-if="row.what === 'document'" :to="{ path: `/legal/cross-border/documents/${row.id}`, query: { entity: entityId } }" class="name"><bdi>{{ row.name }}</bdi></router-link>
              <bdi v-else>{{ row.name ?? t(`legal.crossBorder.flow.${row.flow}`) }}</bdi>
            </template>
            <template #cell-on="{ row }">{{ formatDate(row.on, locale) }}</template>
            <template #cell-flow="{ row }">{{ t(`legal.crossBorder.flow.${row.flow}`) }}</template>
            <template #cell-amount="{ row }">
              <MoneyText v-if="row.amount" :metric="asFigure(row.amount)" />
              <span v-else class="under">{{ t('legal.shared.withheld') }}</span>
            </template>
          </DataTable>
        </template>
        <NothingYet v-else :text="word('noTransactions')" />
      </PageSection>
      <ul v-if="totals.length > 0" class="totals">
        <li v-for="row in totals" :key="row.key">
          <span>{{ row.label }} <span class="under">{{ isolateFigures(row.value) }}</span></span>
          <MoneyText :metric="asFigure(row.amount)" />
        </li>
      </ul>
      <ListNotes :notes="below" />

      <PageSection v-if="paper.rules.length > 0" :title="word('rules')">
        <BoxedRegion>
          <ul class="rules">
            <li v-for="rule in paper.rules" :key="rule.rule_version_id">
              <bdi>{{ inLocale(rule, 'title', locale) }}</bdi>
              <span class="under">{{ isolateFigures(t('legal.crossBorder.answer.ruleIn', { place: inLocale(paper.jurisdiction, 'name', locale), v: asWritten(rule.version_label) })) }}</span>
              <span class="under">{{ t(`legal.crossBorder.answer.outcome.${rule.says}`) }}</span>
            </li>
          </ul>
        </BoxedRegion>
      </PageSection>

      <PageSection v-if="paper.versions.length > 1" :title="word('versions')">
        <ul class="versions">
          <li v-for="one in paper.versions" :key="one.id">
            <router-link v-if="one.id !== paper.id" :to="`/legal/cross-border/transfer-pricing/${one.id}`">{{ isolateFigures(word('version', { n: one.version })) }}</router-link>
            <strong v-else>{{ isolateFigures(word('version', { n: one.version })) }}</strong>
            {{ word(`state.${one.state}`) }}
          </li>
        </ul>
      </PageSection>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.step { margin-block-start: var(--space-3); }
.name { color: var(--text); font-weight: 500; text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.totals, .rules, .versions { margin: 0; padding: 0; list-style: none; }
.totals { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); font-size: var(--type-1); }
.totals li { display: flex; align-items: baseline; gap: var(--space-3); }
.rules li { padding-block: var(--space-2); font-size: var(--type-1); }
.rules li + li { border-block-start: 1px solid var(--border); }
.versions { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.versions a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
