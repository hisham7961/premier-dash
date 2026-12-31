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
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MoneyText from '../../components/MoneyText.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import RecordState from '../../components/legal/RecordState.vue';
import ResultInRange from '../../components/legal/crossBorder/ResultInRange.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import SoldAndBought from '../../components/legal/crossBorder/SoldAndBought.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useRecordResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { usePricingActs } from '../../components/legal/crossBorder/usePricingActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { asFigure, measured } from '../../lib/crossBorder.js';
import { formatDate, formatDateRange, formatNumber } from '../../lib/format.js';

const route = useRoute();
const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('tax.prepare_calculations'));
/** It waits for this reader: a draft somebody may prepare further, or approve once they are asked. */
const isTheirs = computed(() => paper.value.state === 'draft' && (mayWrite.value || (paper.value.approval && auth.can('tax.review_calculations'))));
const isInHand = useNarrow();
const maySave = computed(() => auth.can('reports.export') && auth.can('finance.view'));
const word = (key, values) => t(`legal.crossBorder.pricing.${key}`, values);

const id = computed(() => Number(route.params.id));
const { entityId } = useLegalEntity();
const resource = useRecordResource((entity, signal) => api.workpaper(entity, id.value, signal), () => id.value);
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
/** What keeps it from being approved as it stands. */
const stops = computed(() => [
    paper.value.has_drifted ? word('drifted') : null,
    paper.value.state === 'draft' && paper.value.rules.length === 0 ? word('noRules') : null,
].filter(Boolean));

const stated = (value) => value ?? word('notStated');
const argument = computed(() => [
    // An agreement whose name this reader is not told is said by its kind, which is what the file is filed under.
    { key: 'about', label: word('about'), value: paper.value.arrangement ? paper.value.arrangement.title ?? category.value : word('onDealings') },
    { key: 'method', label: word('methodLabel'), value: stated(paper.value.method && word(`method.${paper.value.method}`)), note: paper.value.method_reason && asWritten(paper.value.method_reason) },
    { key: 'tested', label: word('testedLabel'), value: stated(paper.value.tested_party && word(`tested.${paper.value.tested_party}`)) },
    { key: 'benchmark', label: word('benchmark'), value: stated(paper.value.benchmark_source), note: paper.value.benchmark_document && (paper.value.benchmark_document.masked ? t('legal.shared.withheld') : asWritten(inLocale(paper.value.benchmark_document, 'title', locale.value))) },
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
    name: t(`legal.crossBorder.flow.${row.flow}`),
    says: tn('legal.crossBorder.ledger.is', row.count),
    amount: row.amount,
})));
const below = computed(() => [
    paper.value.transactions_left_out > 0 ? tn('legal.crossBorder.pricing.leftOut', paper.value.transactions_left_out) : null,
    paper.value.amounts_withheld ? t('legal.shared.amountsWithheld') : null,
    paper.value.estimates_withheld ? t('legal.shared.estimatesWithheld') : null,
].filter(Boolean));
</script>

<template>
  <LegalPage parted :title="title" :purpose="word('oneSubtitle')" entity>
    <template v-if="paper && !isInHand" #actions>
      <UiButton v-if="mayWrite && paper.state !== 'superseded'" size="sm" @click="acts.change(paper)">{{ word('change') }}</UiButton>
      <UiButton v-if="maySave" size="sm" @click="acts.save(paper)">{{ word('file') }}</UiButton>
    </template>
    <CrossBorderTabs />

    <RecordState :resource="resource" :title="word('missingTitle')" :body="word('missingBody')">
      <LeadArea form="step" :class="{ result: paper.tested_result !== null }" :label="word('result')" :period="formatDateRange(paper.period_from, paper.period_to, locale)" :statement="measured(paper.tested_result, paper.range_unit) ?? word('notStated')" :finding="totals.length > 0 ? `${word('conclusion')}: ${stated(paper.conclusion)}` : null">
        <ResultInRange :file="paper" />
        <template #beside="{ grips }">
          <Tile :rank="isTheirs ? 'signal' : null" :hue="isTheirs ? null : 'graphite'" :title="t('legal.shared.standing')" :grips="grips">
            <p class="large">{{ word(`state.${paper.state}`) }}</p>
            <p class="says">{{ isolateFigures(signed) }}</p>
            <p v-for="note in stops" :key="note" class="says strong">{{ note }}</p>
            <div v-if="paper.state === 'draft'" class="onward">
              <ApprovalStep leads :approval="paper.approval" :may="paper.approval ? auth.can('tax.review_calculations') : mayWrite" :action="word('approve')" @ask="acts.ask(paper)" @carry-out="acts.approve(paper)" />
            </div>
          </Tile>
        </template>
        <template #others>
          <!-- What was concluded reads under the result it is about, and here stands what the file has priced. -->
          <Tile v-if="totals.length > 0" :title="word('transactions')" hue="sky"><SoldAndBought class="priced" :flows="totals" /></Tile>
          <Tile v-else :title="word('conclusion')" hue="sky"><p class="concluded"><bdi>{{ stated(paper.conclusion) }}</bdi></p></Tile>
        </template>
      </LeadArea>
      <!-- In a hand the result stands in the first window, and what can be done with the file comes after how it stands. -->
      <div v-if="isInHand && (maySave || (mayWrite && paper.state !== 'superseded'))" class="doings">
        <UiButton v-if="mayWrite && paper.state !== 'superseded'" size="sm" @click="acts.change(paper)">{{ word('change') }}</UiButton>
        <UiButton v-if="maySave" size="sm" @click="acts.save(paper)">{{ word('file') }}</UiButton>
      </div>
      <NoteLine marked :notes="[inLocale(resource.data.value.meta, 'note', locale)]" />

      <Sheet :title="word('argument')">
        <SheetPart><FactList :facts="argument" /></SheetPart>
        <SheetPart v-if="paper.rules.length > 0" :title="word('rules')">
          <ul class="rules">
            <li v-for="rule in paper.rules" :key="rule.rule_version_id">
              <bdi>{{ inLocale(rule, 'title', locale) }}</bdi>
              <span class="under">{{ isolateFigures(t('legal.crossBorder.answer.ruleIn', { place: inLocale(paper.jurisdiction, 'name', locale), v: asWritten(rule.version_label) })) }}</span>
              <span class="under">{{ t(`legal.crossBorder.answer.outcome.${rule.says}`) }}</span>
            </li>
          </ul>
        </SheetPart>
        <SheetPart v-if="paper.versions.length > 1" :title="word('versions')">
          <ul class="versions">
            <li v-for="one in paper.versions" :key="one.id">
              <router-link v-if="one.id !== paper.id" :to="`/legal/cross-border/transfer-pricing/${one.id}`">{{ isolateFigures(word('version', { n: one.version })) }}</router-link>
              <strong v-else>{{ isolateFigures(word('version', { n: one.version })) }}</strong>
              {{ word(`state.${one.state}`) }}
            </li>
          </ul>
        </SheetPart>
      </Sheet>

      <Sheet :title="word('transactions')">
        <SheetPart v-if="priced.length > 0" flush>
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
        </SheetPart>
        <SheetPart v-else><NothingYet :text="word('noTransactions')" /></SheetPart>
        <template v-if="below.length > 0" #foot><ListNotes :notes="below" /></template>
      </Sheet>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
/* The answer is a figure here, written in the unit it was measured in, and so stands as large as one. */
.result :deep(.area__figure--words) { font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.doings { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.large { margin: 0; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.strong { font-weight: var(--weight-name); }
.concluded { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.onward { margin-block-start: auto; padding-block-start: var(--space-3); }
.name { color: var(--text); font-weight: var(--weight-name); text-decoration: none; }
.name:hover { text-decoration: underline; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.rules, .versions { margin: 0; padding: 0; list-style: none; }
.rules li { padding-block: var(--space-2); font-size: var(--type-1); }
.versions { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.versions a { font-weight: var(--weight-name); color: inherit; text-decoration-line: underline; }
</style>
