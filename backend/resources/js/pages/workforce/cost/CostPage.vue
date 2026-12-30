<script setup>
/*
 * One month of what the office cost: what was charged, estimated and held apart, what waits for money, the
 * limits, what the month may come to, where it went, and what was done without paying.
 */
import { computed } from 'vue';
import AlertBanner from '../../../components/AlertBanner.vue';
import CostTabs from '../../../components/workforce/cost/CostTabs.vue';
import DivisionPart from '../../../components/workforce/cost/DivisionPart.vue';
import LeadFigure from '../../../components/LeadFigure.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LimitRows from '../../../components/workforce/cost/LimitRows.vue';
import MonthPicker from '../../../components/workforce/cost/MonthPicker.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OutlookPart from '../../../components/workforce/cost/OutlookPart.vue';
import PartsOfCost from '../../../components/workforce/cost/PartsOfCost.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import SavingsPart from '../../../components/workforce/cost/SavingsPart.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UsedLine from '../../../components/workforce/cost/UsedLine.vue';
import UiButton from '../../../components/UiButton.vue';
import WaitingForMoney from '../../../components/workforce/cost/WaitingForMoney.vue';
import WhereItWent from '../../../components/workforce/cost/WhereItWent.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { WAYS, digitsOfSpent, inDollars, written } from '../../../lib/workforce/cost.js';
import { exportsApi } from '../../../api/endpoints.js';
import { formatBucket, formatDate } from '../../../lib/format.js';
import { saidIn } from '../../../lib/bilingual.js';
import { saveResponse, tokenOf } from '../../../lib/download.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.${key}`, words);

const { filters, set } = useAddressFilters(['month', 'by']);
const month = computed(() => (/^\d{4}-\d{2}$/.test(filters.value.month) ? filters.value.month : ''));
const costs = useWorkforceResource((ask) => ask('/costs', month.value ? { month: month.value } : {}), { also: () => month.value });
const now = computed(() => costs.data.value?.data ?? null);

const isThisMonth = computed(() => now.value.period.month === now.value.period.now);
const lead = computed(() => {
    const { period, spent } = now.value;
    const label = say('lead.spent', { month: formatBucket(period.from, 'month', locale.value, { long: true }) });

    return Number(spent.total) === 0 ? { label, statement: say('lead.nothing') } : { label, metric: inDollars(spent.total, digitsOfSpent(spent)) };
});
const isBare = computed(() => isThisMonth.value && !now.value.pays_for_something && !now.value.division && Number(now.value.spent.total) === 0 && now.value.used.calls === 0 && now.value.waits_for_a_budget.length + now.value.limits.length === 0);
const asides = computed(() => {
    const { beside, not_billed: open, billed_late: late } = now.value.spent;

    return [
        beside && Number(beside.amount) > 0 ? say('lead.beside', { amount: written(beside.amount, beside.currency, locale.value), day: formatDate(beside.rate_on, locale.value) }) : null,
        open > 0 ? tn('workforce.cost.lead.notBilled', open) : null,
        late > 0 ? tn('workforce.cost.lead.billedLate', late) : null,
    ].filter(Boolean);
});
const notes = computed(() => [
    saidIn(now.value.watching, locale.value), say('notes.apart'), say('notes.late'), say('notes.ledger'),
    ...now.value.not_measured.map((key) => say(`notes.not_measured.${key}`)), say('notes.digits'),
]);

const office = useWorkforceApi();
const dialog = useDialog();
const FORMATS = ['pdf', 'xlsx', 'csv'];
/** The file holds what the page shows: its month, told apart in the way that is chosen on it. */
const takeFile = () => {
    const { period, division } = now.value;
    const by = WAYS.includes(filters.value.by) ? filters.value.by : WAYS[0];

    return dialog.ask({
        title: say('file.title'), action: say('file.make'), said: say('file.saved'), held: { format: FORMATS[0] },
        body: say(division ? 'file.bodyOfGroup' : 'file.body', { month: formatBucket(period.from, 'month', locale.value, { long: true }), way: say(`ways.${by}`) }),
        fields: [{ key: 'format', type: 'choice', label: say('file.format'), required: true, options: FORMATS.map((value) => ({ value, label: say(`file.formats.${value}`) })) }],
        send: async ({ format }) => {
            const { data } = await office.post('/costs/files', { format, by, month: period.month });
            await saveResponse(await exportsApi.download(tokenOf(data.download_url)), `costs-${period.month}.${format}`);
        },
    });
};
</script>

<template>
  <WorkforcePage :title="say('pages.cost')" :subtitle="say('subtitle')">
    <template v-if="now?.may.includes('file') && !isBare" #actions><UiButton @click="takeFile">{{ say('file.title') }}</UiButton></template>
    <CostTabs />
    <ResourceState :resource="costs" :rows="6">
      <!-- Nobody may be paid, nothing was spent and nothing waits: the first budget is the first step. The months before stay one press away. -->
      <div v-if="now && isBare" class="parts parts--first"><StateBlock state="empty" leads :title="say('off.title')" :body="`${say('off.body')} ${say('lead.nothing')}.`" :retryable="false">
        <OpenableLink to="/workforce/costs/budgets">{{ say(now.may.includes('ask') ? 'off.set' : 'off.see') }}</OpenableLink>
        <MonthPicker :period="now.period" @choose="(chosen) => set({ month: chosen })" />
      </StateBlock><OutlookPart :outlook="now.outlook" /></div>
      <div v-else-if="now" class="parts">
        <AlertBanner v-if="!now.pays_for_something" tone="info" :title="say('off.title')" :body="say('off.body')">
          <template #actions><OpenableLink to="/workforce/costs/budgets" class="way">{{ say(now.may.includes('ask') ? 'off.set' : 'off.see') }}</OpenableLink></template>
        </AlertBanner>

        <MonthPicker :period="now.period" @choose="(chosen) => set({ month: chosen })" />

        <section class="spent" :aria-label="lead.label">
          <LeadFigure :label="lead.label" :metric="lead.metric" :statement="lead.statement">
            <template v-if="asides.length > 0" #answer><SaidLines :said="asides" /></template>
            <template v-if="now.used.calls > 0" #default><UsedLine :used="now.used" /></template>
          </LeadFigure>
          <PartsOfCost v-if="Number(now.spent.total) > 0" :spent="now.spent" />
        </section>

        <WaitingForMoney v-if="isThisMonth" :orders="now.waits_for_a_budget" :all="now.waits_for_a_budget_in_all" :may-be-more="now.may_be_more">
          <template v-if="now.may.includes('ask') && now.waits_for_a_budget.length > 0" #actions><OpenableLink to="/workforce/costs/budgets" class="way">{{ say('off.set') }}</OpenableLink></template>
        </WaitingForMoney>
        <WorkforceRegion v-if="isThisMonth" :title="say('limits.title')" :is-empty="() => now.limits.length === 0" :empty="say('limits.none')">
          <LimitRows :limits="now.limits" />
          <p class="more">{{ say('limits.others') }}</p>
        </WorkforceRegion>
        <OutlookPart v-if="isThisMonth" :outlook="now.outlook" />

        <WhereItWent :month="month" :way="filters.by" @way="(by) => set({ by })" />
        <DivisionPart v-if="now.division" :division="now.division" :may-divide="now.may.includes('divide')" @changed="costs.load()" />
        <SavingsPart :savings="now.savings" />

        <WorkforceRegion :title="say('notes.title')"><SaidLines :said="notes" /></WorkforceRegion>
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-5); }
.parts > * { min-width: 0; }
.parts--first { gap: var(--space-2); }
.spent { display: grid; gap: var(--space-3); }
.more { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 44px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
