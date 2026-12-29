<script setup>
/*
 * The figures of one period as its books hold them: what the checks made of them, the bank and cash
 * accounts with the bank's own statement beside them, and the tax with the paper behind it.
 */
import { computed } from 'vue';
import ClosingChecks from './ClosingChecks.vue';
import ClosingStatements from './ClosingStatements.vue';
import DataTable from '../../DataTable.vue';
import FigureStrip from '../../FigureStrip.vue';
import FigureValue from '../../FigureValue.vue';
import ListNotes from '../ListNotes.vue';
import OpenableLink from '../OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import ResourceState from '../../ResourceState.vue';
import { closing as api } from '../../../api/endpoints.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { inView } from '../../../lib/share.js';
import { isAvailable, unavailableText } from '../../../lib/metric.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useFilterStore } from '../../../stores/filters.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const chosen = useFilterStore();

const read = (loader) => useCompanyResource((signal) => loader(props.one.id, signal), () => props.one.id);
const [money, tax, paper] = [read(api.bankAndCash), read(api.tax), read(api.taxWorkingPaper)];

const words = (row, key) => inLocale(row, key, locale.value);
const heading = (area, keys, numeric = keys.slice(1)) => keys.map((key) => ({
    key, label: t(`legal.closing.${area}.${key}`), primary: key === keys[0], numeric: numeric.includes(key),
    ...(key === 'balance' ? { share: inView(accounts.value, (row) => row.balance?.value, (row) => row.balance?.currency), hue: 'azure' } : {}),
}));

/* ── Bank and cash ─────────────────────────────────────────────────────────────────────── */

const accounts = computed(() => (money.data.value?.data.journals ?? []).map((row) => ({
    id: row.journal, account: words(row, 'name') ?? row.code, opening: row.opening, moneyIn: row.money_in, moneyOut: row.money_out,
    balance: row.recorded_balance, unmatched: row.not_matched_yet,
})));
const accountColumns = computed(() => heading('bank', ['account', 'opening', 'moneyIn', 'moneyOut', 'balance', 'unmatched']));

/* ── Tax ───────────────────────────────────────────────────────────────────────────────── */

const recorded = computed(() => ['charged', 'collected', 'recoverable', 'paid', 'outstanding'].map((key) => ({
    key, label: t(`legal.closing.tax.${key}`), metric: tax.data.value?.data.recorded[key],
})));
/** What the rules give, and how far that is from the books: a difference needs both. */
const estimated = computed(() => {
    const { modelled, difference } = tax.data.value?.data ?? {};

    return [
        { key: 'estimate', label: t('legal.closing.tax.estimate'), metric: modelled?.output_tax },
        isAvailable(modelled?.output_tax) && { key: 'difference', label: t('legal.closing.tax.difference'), metric: difference?.output_tax, signed: true },
    ].filter(Boolean);
});

/** Every figure of a strip missing for one reason, which is the reader's role or books that say nothing of tax: it is said once. */
function shut(figures) {
    const reasons = new Set(figures.map(({ metric }) => (['not_permitted', 'not_said_by_own_entries'].includes(metric?.reason) ? unavailableText(metric, t, locale.value) : null)));

    return reasons.size === 1 ? [...reasons][0] : null;
}

/* ── The working paper ─────────────────────────────────────────────────────────────────── */

const sheet = computed(() => paper.data.value?.data ?? {});
const lines = computed(() => (sheet.value.lines ?? []).map((line, id) => ({ ...line, id })));
const lineColumns = computed(() => heading('paper', ['tax', 'rate', 'base', 'amount', 'records']));

/** The register opens on the dates and the company chosen for every report, so these are chosen first. */
function chooseForTheRegister() {
    chosen.setCompanies([props.one.company_id]);
    chosen.setCustomRange(sheet.value.register.from, sheet.value.register.to);
}
</script>

<template>
  <ClosingChecks :one="one" :dialog="dialog" />

  <Tile :title="t('legal.closing.bank.title')" :wide="12">
    <ResourceState :resource="money" :rows="3">
      <p v-if="money.data.value.data.state !== 'ok'" class="quiet">{{ words(money.data.value.data, 'reason') }}</p>
      <p v-else-if="accounts.length === 0" class="quiet">{{ t('legal.closing.bank.none') }}</p>
      <template v-else>
        <div class="framed">
          <DataTable :columns="accountColumns" :rows="accounts">
            <template v-for="key in ['opening', 'moneyIn', 'moneyOut', 'balance', 'unmatched']" :key="key" #[`cell-${key}`]="{ value }"><FigureValue :metric="value" /></template>
          </DataTable>
        </div>
        <ListNotes :notes="[money.data.value.data.what_this_is[locale]]" />
      </template>
    </ResourceState>
  </Tile>

  <ClosingStatements v-if="money.data.value?.data.statements" :statements="money.data.value.data.statements" />

  <Tile :title="t('legal.closing.tax.title')" :wide="12">
    <template v-if="tax.data.value" #acts>
      <OpenableLink :to="{ name: 'legal.taxPosition', query: { entity: tax.data.value.data.legal_entity?.id } }" class="more">{{ t('legal.closing.tax.more') }}</OpenableLink>
    </template>
    <ResourceState :resource="tax" :rows="3">
      <div class="stack">
        <p v-if="shut(recorded)" class="quiet">{{ shut(recorded) }}</p>
        <FigureStrip v-else :figures="recorded" basis />
        <FigureStrip v-if="!shut(estimated)" :figures="estimated" />
        <p v-else-if="shut(estimated) !== shut(recorded)" class="quiet">{{ shut(estimated) }}</p>
      </div>
    </ResourceState>
  </Tile>

  <Tile :title="t('legal.closing.paper.title')" :wide="12">
    <template v-if="sheet.register && lines.length > 0 && auth.can('reports.view')" #acts><router-link :to="{ name: 'reports', query: { report: sheet.register.report } }" class="more" @click="chooseForTheRegister">{{ t('legal.closing.paper.register') }}</router-link></template>
    <ResourceState :resource="paper" :rows="3">
      <p v-if="sheet.state !== 'ok'" class="quiet">{{ words(sheet, 'reason') }}</p>
      <p v-else-if="lines.length === 0" class="quiet">{{ t('legal.closing.paper.none') }}</p>
      <template v-else>
        <div class="framed">
          <DataTable :columns="lineColumns" :rows="lines" :totals="{ amount: sheet.totals.tax_net }" :totals-label="t('legal.closing.paper.total')">
            <template #cell-tax="{ row }">
              <bdi>{{ row.tax }}</bdi>
              <span class="under">{{ t(row.direction === 'collected' ? 'legal.closing.paper.collected' : 'legal.closing.paper.paidOn') }}</span>
            </template>
            <template #cell-rate="{ row, isTotal }"><span v-if="!isTotal" class="num">{{ row.recorded_rate }}</span></template>
            <template #cell-base="{ value, isTotal }"><FigureValue v-if="!isTotal" :metric="value" /></template>
            <template #cell-amount="{ value }"><FigureValue :metric="value" /></template>
            <template #cell-records="{ row, isTotal }"><span v-if="!isTotal" class="num">{{ formatNumber(row.postings, { locale }) }}</span></template>
          </DataTable>
        </div>
        <p v-if="!sheet.lines_agree_with_totals" class="late" role="alert">{{ t('legal.closing.paper.disagree') }}</p>
      </template>
    </ResourceState>
  </Tile>
</template>

<style scoped>
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.late { margin: var(--space-2) 0 0; font-size: var(--type-1); font-weight: 500; color: var(--danger-text); }
.stack { display: grid; gap: var(--space-3); }
.more { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
