<script setup>
/*
 * One month of what the office cost, and whether what it may spend will last: the amount leads over the band of its parts and the limits of
 * the month, each a bar against how much of the month is over. What the month may come to is hatched against what the office
 * may spend. Beside it stand on lime the tasks that wait for money; where none does, the limit nearest its end, or while nothing is used what the office has left; the lead then leaves that limit out.
 */
import { computed } from 'vue';
import AlertBanner from '../../../components/AlertBanner.vue';
import CostTabs from '../../../components/workforce/cost/CostTabs.vue';
import DivisionPart from '../../../components/workforce/cost/DivisionPart.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LimitsDrawn from '../../../components/workforce/cost/LimitsDrawn.vue';
import MonthPicker from '../../../components/workforce/cost/MonthPicker.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OutlookPart from '../../../components/workforce/cost/OutlookPart.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PartsOfCost from '../../../components/workforce/cost/PartsOfCost.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RoomLeft from '../../../components/workforce/cost/RoomLeft.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import SavingsPart from '../../../components/workforce/cost/SavingsPart.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import WaitingForMoney from '../../../components/workforce/cost/WaitingForMoney.vue';
import WhereItWent from '../../../components/workforce/cost/WhereItWent.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { WAYS, digitsOfSpent, inDollars, shareOf, written } from '../../../lib/workforce/cost.js';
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
const isBare = computed(() => now.value !== null && isThisMonth.value && !now.value.pays_for_something && Number(now.value.spent.total) === 0 && now.value.used.calls === 0 && now.value.waits_for_a_budget.length + now.value.limits.length === 0);
const asides = computed(() => {
    const { beside, not_billed: open, billed_late: late } = now.value.spent;

    return [
        beside && Number(beside.amount) > 0 ? say('lead.beside', { amount: written(beside.amount, beside.currency, locale.value), day: formatDate(beside.rate_on, locale.value) }) : null,
        open > 0 ? tn('workforce.cost.lead.notBilled', open) : null,
        late > 0 ? tn('workforce.cost.lead.billedLate', late) : null,
    ].filter(Boolean);
});
const isOfOffice = (one) => one.scope === 'office' && one.window === 'month' && (one.unit ?? 'money') === 'money' && !one.provider;
/** The limit most of which is used: it is the one that stops work first. While all of them stand equal, that of the whole office, which holds the others. */
const nearest = computed(() => now.value.limits.filter((one) => one.share !== null && one.begins_again !== null)
    .sort((one, other) => (shareOf(other.taken, other.limit) - shareOf(one.taken, one.limit)) || (Number(isOfOffice(other)) - Number(isOfOffice(one))))[0] ?? null);
const waits = computed(() => isThisMonth.value && now.value.waits_for_a_budget.length > 0);
const beside = computed(() => (waits.value || !isThisMonth.value ? null : nearest.value));
const others = computed(() => now.value.limits.filter((one) => one !== beside.value));
const ofOffice = computed(() => now.value.limits.find(isOfOffice)?.limit ?? null);
const notes = computed(() => [
    saidIn(now.value.watching, locale.value), say('notes.apart'), say('notes.late'), say('notes.ledger'), say('limits.others'),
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
    <MonthPicker v-if="!isBare" bar :period="now?.period ?? null" @choose="(chosen) => set({ month: chosen })" />
    <CostTabs />
    <ResourceState :resource="costs" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :rows="[200, 260]" @retry="again" /></template>
      <!-- Nobody may be paid, nothing was spent and nothing waits: the first budget is the first step. The months before stay one press away, and so does how a group divides what will be spent. -->
      <div v-if="now && isBare" class="parts parts--first"><StateBlock state="empty" leads :title="say('off.title')" :body="`${say('off.body')} ${say('lead.nothing')}.`" :retryable="false">
        <OpenableLink to="/workforce/costs/budgets">{{ say(now.may.includes('ask') ? 'off.set' : 'off.see') }}</OpenableLink>
        <MonthPicker :period="now.period" @choose="(chosen) => set({ month: chosen })" />
      </StateBlock><TileGrid><Tile :wide="12" :title="say('outlook.title')"><OutlookPart named :outlook="now.outlook" /></Tile></TileGrid>
        <p v-if="now.may_be_more" class="more">{{ say('load.more') }}</p>
        <SavingsPart v-if="now.savings.orders_done > 0" :savings="now.savings" />
        <DivisionPart v-if="now.division" :division="now.division" :may-divide="now.may.includes('divide')" @changed="costs.load()" />
      </div>
      <div v-else-if="now" class="parts">
        <AlertBanner v-if="!now.pays_for_something" tone="info" :title="say('off.title')" :body="say('off.body')">
          <template #actions><OpenableLink to="/workforce/costs/budgets" class="way">{{ say(now.may.includes('ask') ? 'off.set' : 'off.see') }}</OpenableLink></template>
        </AlertBanner>

        <LeadArea :label="lead.label" :metric="lead.metric" :statement="lead.statement" form="step" stacked>
          <template v-if="asides.length > 0" #change><SaidLines :said="asides" /></template>
          <div class="lead">
            <PartsOfCost v-if="Number(now.spent.total) > 0" :spent="now.spent" />
            <section v-if="isThisMonth && (others.length > 0 || !beside)" :aria-label="say('limits.title')">
              <h2 class="lead__title">{{ say('limits.title') }}</h2>
              <LimitsDrawn v-if="others.length > 0" :limits="others" />
              <p v-else>{{ say('limits.none') }}</p>
            </section>
            <OutlookPart v-if="isThisMonth" :outlook="now.outlook" :limit="ofOffice" />
          </div>
          <template v-if="waits || beside" #beside="{ grips }">
            <WaitingForMoney v-if="waits" :orders="now.waits_for_a_budget" :all="now.waits_for_a_budget_in_all" :may-be-more="now.may_be_more" :may-ask="now.may.includes('ask')" :grips="grips" />
            <RoomLeft v-else :limit="beside" :grips="grips" />
          </template>
          <template #others><SavingsPart :savings="now.savings" /></template>
        </LeadArea>

        <WhereItWent :month="month" :way="filters.by" :used="now.used" @way="(by) => set({ by })" />
        <DivisionPart v-if="now.division" :division="now.division" :may-divide="now.may.includes('divide')" @changed="costs.load()" />
        <p v-if="isThisMonth && !waits" class="more">{{ say('waits.none') }}{{ now.may_be_more ? ` ${say('load.more')}` : '' }}</p>
        <FoldedPart :label="say('notes.title')"><SaidLines :said="notes" /></FoldedPart>
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-4); }
.parts > * { min-width: 0; }
.parts--first { gap: var(--space-2); }
.lead { display: grid; gap: var(--space-6); }
.lead__title { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.more { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 44px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
