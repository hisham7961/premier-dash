<script setup>
/* One version of a budget, beside what holds and beside every version that was: what was approved is never written over. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import WhereItGoes from './WhereItGoes.vue';
import { usePlanningWords } from '../../../lib/enterprise/planning.js';
import { useBudgetForms } from './useBudgetForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';

const route = useRoute();
const router = useRouter();
const { word, say, day, span, entity, toneOf, signed, titled, amount, inWords } = usePlanningWords();
const api = useEnterpriseApi();
const at = computed(() => `/budgets/${route.params.version}`);
const answer = useEnterpriseResource((ask) => ask(at.value));
const plan = computed(() => answer.data.value?.data);
const mayPlan = computed(() => answer.data.value?.meta?.may_plan === true);
const isDraft = computed(() => plan.value?.state.value === 'draft');
const inWork = computed(() => plan.value?.versions.some(({ state }) => ['draft', 'asked'].includes(state.value)));
const holds = computed(() => plan.value?.versions.find(({ state }) => state.value === 'approved'));

const facts = computed(() => (plan.value ? [
    { label: word('total'), value: amount(plan.value.total, plan.value) }, { label: word('scope'), value: [say(plan.value.scope.title), plan.value.scope.value === 'company' ? null : inWords(plan.value.label)].filter(Boolean).join(': ') },
    plan.value.covers ? { label: word('madeOfWhat', { what: say(plan.value.covers.dimension) }), value: plan.value.covers.members.map(inWords).join(' · ') } : null,
    { label: word('year'), value: span([plan.value.starts_on, plan.value.ends_on].map((one) => one.slice(0, 7))) }, { label: word('spread'), value: say(plan.value.spread.title) },
    { label: word('counted'), value: `${say(plan.value.basis.title)} · ${say(plan.value.tax)}` },
    plan.value.holds_from ? { label: word('holdsFrom'), value: day(plan.value.holds_from) } : null,
    { label: word('alertAt'), value: `${plan.value.alert_at_percent}%${plan.value.minds_the_pace ? ` · ${word('paceToo')}` : ''}` },
    Object.keys(plan.value.rates).length ? { label: word('rates'), value: Object.entries(plan.value.rates).map(([from, rate]) => `1 ${from} = ${rate} ${plan.value.currency}`).join(' · ') } : null,
].filter(Boolean).map((one) => ({ key: one.label, ...one })) : []));

const spanOf = ({ start, end }) => span([start, end].map((one) => one.slice(0, 7)));
const others = computed(() => (plan.value?.versions ?? []).filter(({ id }) => id !== plan.value.id));
const columns = computed(() => [
    { key: 'period', label: word('period'), primary: true }, { key: 'this', label: word('version', { n: plan.value.number }), align: 'end' }, ...others.value.map(({ id, number }) => ({ key: `v${id}`, label: word('version', { n: number }), align: 'end' })),
    ...(plan.value.counts ? [{ key: 'pieces', label: inWords(plan.value.counts), align: 'end' }] : []), ...(holds.value ? [{ key: 'holds', label: word('measuredAgainst'), align: 'end' }] : []),
]);
const rows = computed(() => (plan.value?.periods ?? []).map((one) => ({
    id: one.start, period: spanOf(one), this: amount(one.amount, plan.value), pieces: one.pieces === null ? '' : amount(one.pieces, { currency: '', decimals: 0 }).trim(),
    holds: one.holds ? `${amount(one.holds.amount, plan.value)}${one.holds.version ? ` (${one.holds.version})` : ''}` : '',
    ...Object.fromEntries(others.value.map((its) => [`v${its.id}`, its.periods.some(({ start }) => start === one.start) ? amount(its.periods.find(({ start }) => start === one.start).amount, its) : ''])),
})));
const versions = computed(() => (plan.value?.versions ?? []).map((one) => ({
    key: one.id, one, name: word('version', { n: one.number }), to: one.id === plan.value.id ? null : { path: `/enterprise/budgets/${one.id}`, query: entity.value }, state: say(one.state.title), tone: toneOf(one), quote: one.why,
    about: [amount(one.total, one), ...signed(one), one.holds_from ? word('holdsFromDay', { day: day(one.holds_from) }) : null],
})));

const dialog = useDialog(answer.load);
const { change, revise } = useBudgetForms(dialog, api, ({ data }) => (data.id === plan.value.id ? answer.load() : router.push({ path: `/enterprise/budgets/${data.id}`, query: entity.value })));
const lock = () => ({ lock_version: plan.value.lock_version });
const ask = () => dialog.ask({ title: word('askTitle'), action: word('ask'), body: word('askMeans'), said: word('asked'), fields: [], send: () => api.post(`${at.value}/ask`, lock()) });
const throwAway = () => dialog.ask({ title: word('throwTitle'), action: word('throwAway'), body: word('throwMeans'), said: word('thrown'), fields: [], send: () => api.delete(at.value, lock()), after: () => router.push({ path: '/enterprise/budgets', query: entity.value }) });
</script>

<template>
  <EnterprisePage :title="plan ? titled(plan) : word('pages.budget')" :subtitle="plan ? word('version', { n: plan.number }) : undefined">
    <template v-if="mayPlan && plan" #actions>
      <template v-if="isDraft">
        <UiButton variant="secondary" @click="throwAway">{{ word('throwAway') }}</UiButton>
        <UiButton variant="secondary" :disabled="dialog.opening.value !== null" @click="change(plan)">{{ word('change') }}</UiButton>
        <UiButton @click="ask">{{ word('ask') }}</UiButton>
      </template>
      <UiButton v-else-if="!inWork" :disabled="dialog.opening.value !== null" @click="revise(plan.about, { total: plan.total })">{{ word('revise') }}</UiButton>
    </template>
    <ResourceState :resource="answer" :rows="6">
      <PageSection v-if="plan" :title="word('whatItSays')" :subtitle="plan.why">
        <p class="stands"><StatusChip :label="say(plan.state.title)" :tone="toneOf(plan)" /> <span v-for="line in signed(plan).filter(Boolean)" :key="line">{{ line }}</span></p>
        <FactList :facts="facts" />
        <ApprovalsLink v-if="plan.approval_id" />
      </PageSection>
      <PageSection v-if="plan" :title="word('byPeriod')" :subtitle="holds ? word('byPeriodMeans') : word('nothingHolds')">
        <DataTable :columns="columns" :rows="rows" framed>
          <template v-for="column in columns.slice(1)" :key="column.key" #[`cell-${column.key}`]="{ value }"><bdi dir="ltr">{{ value }}</bdi></template>
        </DataTable>
      </PageSection>
      <WhereItGoes v-if="plan?.state.value === 'approved'" :key="plan.id" :version="plan.id" />
      <PageSection v-if="versions.length > 1" :title="word('versions')" :subtitle="word('versionsMean')"><RowList :rows="versions" /></PageSection>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); align-items: center; margin: 0 0 var(--space-3); color: var(--text-muted); }
</style>
