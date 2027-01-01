<script setup>
/*
 * One version of a budget. What does it ask of its year, and how is the year going against it? One that holds opens with where the year is
 * going. One that is written, asked for or replaced opens with what it says of each period, against what holds for that period. Beside it stands
 * what it rests on, or on lime what it needs from somebody. Every version that was stands below: what was approved is never written over.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import DataTable from '../../../components/DataTable.vue';
import DropMenu from '../../../components/ui/DropMenu.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MoneyText from '../../../components/MoneyText.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PeriodColumns from '../../../components/enterprise/plan/PeriodColumns.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import WhereItGoes from './WhereItGoes.vue';
import { amidLine, asWritten, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatMonthOfYear } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { today } from '../../../lib/legalRisk.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useBudgetForms } from './useBudgetForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { usePlanningWords } from '../../../lib/enterprise/planning.js';

const route = useRoute();
const router = useRouter();
const { locale, word, say, day, span, entity, toneOf, signed, titled, amount, inWords } = usePlanningWords();
const api = useEnterpriseApi();
const at = computed(() => `/budgets/${route.params.version}`);
const answer = useEnterpriseResource((ask) => ask(at.value));
const plan = computed(() => answer.data.value?.data);
const mayPlan = computed(() => answer.data.value?.meta?.may_plan === true);
const isDraft = computed(() => plan.value?.state.value === 'draft');
const inWork = computed(() => plan.value?.versions.some(({ state }) => ['draft', 'asked'].includes(state.value)));
const holds = computed(() => plan.value?.versions.find(({ state }) => state.value === 'approved'));
const mayRevise = computed(() => mayPlan.value && !isDraft.value && !inWork.value);
/** On a phone the act stands at the head of what the budget says, so that no row of its own stands over the first figure. */
const isPhone = useNarrow('row');
const isHeld = computed(() => plan.value?.state.value === 'approved');

/* What it needs from somebody: to be asked for, or to be answered. */
const way = useApprovalsWay();
const waits = computed(() => (isDraft.value && mayPlan.value ? 'ask' : plan.value?.state.value === 'asked' ? 'answer' : null));

const line = (parts) => inOneLine(parts, locale.value);
const facts = computed(() => (plan.value ? [
    { label: word('scope'), value: [say(plan.value.scope.title), plan.value.scope.value === 'company' ? null : inWords(plan.value.label)].filter(Boolean).join(': ') },
    plan.value.covers ? { label: word('madeOfWhat', { what: say(plan.value.covers.dimension) }), value: line(plan.value.covers.members.map(inWords)) } : null,
    { label: word('year'), value: span([plan.value.starts_on, plan.value.ends_on].map((one) => one.slice(0, 7))) }, { label: word('spread'), value: say(plan.value.spread.title) },
    { label: word('counted'), value: line([say(plan.value.basis.title), amidLine(say(plan.value.tax))]) },
    plan.value.holds_from ? { label: word('holdsFrom'), value: day(plan.value.holds_from) } : null,
    { label: word('alertAt'), value: line([`${plan.value.alert_at_percent}%`, plan.value.minds_the_pace ? word('paceToo') : null]) },
    Object.keys(plan.value.rates).length ? { label: word('rates'), value: line(Object.entries(plan.value.rates).map(([from, rate]) => asWritten(`1 ${from} = ${rate} ${plan.value.currency}`))) } : null,
].filter(Boolean).map((one) => ({ key: one.label, ...one })) : []));

const spanOf = ({ start, end }) => span([start, end].map((one) => one.slice(0, 7)));
/** What was approved is told here where the piece beside it cannot tell it. */
const total = computed(() => ({ key: 'total', label: word('total'), value: amount(plan.value.total, plan.value) }));
/* Its periods against what holds for each of them until then. */
const periods = computed(() => plan.value.periods.map((one) => ({
    key: one.start, name: formatMonthOfYear(one.start, locale.value), whole: spanOf(one), value: Number(one.amount), look: plan.value.state.value === 'replaced' ? 'full' : 'open', text: amount(one.amount, plan.value),
    line: one.holds ? Number(one.holds.amount) : null, lineText: one.holds ? line([asWritten(amount(one.holds.amount, plan.value)), one.holds.version ? amidLine(word('version', { n: one.holds.version })) : null]) : null,
})));
const now = computed(() => plan.value.periods.findLast(({ start }) => start <= today())?.start ?? null);

/* Every version beside the others. */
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
    about: [amount(one.total, one), signed(one).filter(Boolean).join('. '), one.holds_from ? word('holdsFromDay', { day: day(one.holds_from) }) : null],
})));

const dialog = useDialog(answer.load);
const { change, revise } = useBudgetForms(dialog, api, ({ data }) => (data.id === plan.value.id ? answer.load() : router.push({ path: `/enterprise/budgets/${data.id}`, query: entity.value })));
const ofThis = () => ({ about: titled(plan.value), note: word('version', { n: plan.value.number }) });
const lock = () => ({ lock_version: plan.value.lock_version });
const ask = () => dialog.ask({ title: word('askTitle'), ...ofThis(), action: word('ask'), body: word('askMeans'), said: word('asked'), fields: [], send: () => api.post(`${at.value}/ask`, lock()) });
const throwAway = () => dialog.ask({ title: word('throwTitle'), ...ofThis(), action: word('throwAway'), body: word('throwMeans'), said: word('thrown'), fields: [], send: () => api.delete(at.value, lock()), after: () => router.push({ path: '/enterprise/budgets', query: entity.value }) });
</script>

<template>
  <EnterprisePage :title="plan ? titled(plan) : word('pages.budget')" :subtitle="plan ? line([word('version', { n: plan.number }), say(plan.state.title)]) : undefined">
    <template v-if="mayPlan && plan" #actions>
      <DropMenu v-if="isDraft" :label="calledBy(word('moreActs'), titled(plan))">
        <template #opener>{{ word('moreActs') }}<UiIcon name="down" :size="14" /></template>
        <button type="button" @click="throwAway">{{ word('throwAway') }}</button>
      </DropMenu>
      <UiButton v-else-if="mayRevise && !isPhone" :disabled="dialog.opening.value !== null" @click="revise(plan.about, { total: plan.total })">{{ word('revise') }}</UiButton>
    </template>
    <ResourceState :resource="answer" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="7" :rows="[420]" @retry="again" /></template>
      <WhereItGoes v-if="isHeld" :key="plan.id" :plan="plan">
        <template #beside="{ grips, isTold }">
          <Tile :title="word('whatItSays')" :wide="12" :grips="grips">
            <template v-if="mayRevise && isPhone" #acts><UiButton size="sm" :disabled="dialog.opening.value !== null" @click="revise(plan.about, { total: plan.total })">{{ word('revise') }}</UiButton></template>
            <p class="why" dir="auto">{{ plan.why }}</p>
            <p v-for="who in signed(plan).filter(Boolean)" :key="who" class="signed">{{ who }}</p>
            <FactList class="facts" :facts="isTold ? facts : [total, ...facts]" />
            <ApprovalsLink v-if="plan.approval_id" />
          </Tile>
        </template>
      </WhereItGoes>
      <Gripping v-else form="step" :stacked="waits !== null" :wide="7" :rows="waits ? [230, 190] : [420, 0]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('whatItPlans')" :wide="12" :grips="grips">
            <p class="total"><MoneyText :value="plan.total" :currency="plan.currency" :decimals="plan.decimals" tone="neutral" /></p>
            <p class="total__name">{{ word('total') }}</p>
            <PeriodColumns v-if="periods.length > 1 || holds" class="periods" :periods="periods" :names="{ full: word('version', { n: plan.number }), open: word('version', { n: plan.number }), line: word('measuredAgainst') }" :label="word('byPeriod')" :hue="plan.direction === 'earn' ? 'violet' : 'coral'" :height="220" :now="now" />
            <p v-if="!holds" class="signed">{{ word('nothingHolds') }}</p>
          </Tile>
        </template>
        <template v-if="waits" #beside="{ grips }">
          <Tile v-bind="onSignal(waits === 'ask' || way !== null)" :title="say(plan.state.title)" :wide="12" :grips="grips">
            <p class="why" dir="auto">{{ plan.why }}</p>
            <p v-for="who in signed(plan).filter(Boolean)" :key="who" class="signed">{{ who }}</p>
            <div class="acts">
              <template v-if="waits === 'ask'"><UiButton variant="primary" @click="ask">{{ word('ask') }}</UiButton><UiButton variant="ghost" :disabled="dialog.opening.value !== null" @click="change(plan)">{{ word('change') }}</UiButton></template>
              <ApprovalsLink v-else act />
            </div>
          </Tile>
        </template>
        <template #[waits?`default`:`beside`]="told">
          <Tile :title="word('whatItSays')" :wide="12" :grips="waits ? {} : told.grips">
            <template v-if="mayRevise && isPhone" #acts><UiButton size="sm" :disabled="dialog.opening.value !== null" @click="revise(plan.about, { total: plan.total })">{{ word('revise') }}</UiButton></template>
            <template v-if="!waits"><p class="why" dir="auto">{{ plan.why }}</p><p v-for="who in signed(plan).filter(Boolean)" :key="who" class="signed">{{ who }}</p></template>
            <FactList class="facts" :facts="facts" />
          </Tile>
        </template>
      </Gripping>
      <Register v-if="versions.length > 1" class="under" opening="line" :label="word('versions')" :noun="word('versions')" :held="versions.length" :notes="[word('versionsMean')]"><RowList :rows="versions" /></Register>
      <FoldedPart class="under" :label="word('versionsByPeriod')">
        <p class="signed means">{{ word('byPeriodMeans') }}</p>
        <DataTable :columns="columns" :rows="rows" framed>
          <template v-for="column in columns.slice(1)" :key="column.key" #[`cell-${column.key}`]="{ value }"><bdi dir="ltr">{{ value }}</bdi></template>
        </DataTable>
      </FoldedPart>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.why, .signed, .total, .total__name { margin: 0; overflow-wrap: anywhere; }
.why { margin-block: var(--space-3) var(--space-2); font-size: var(--type-3); line-height: var(--leading-body); }
.signed { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.means { margin-block-end: var(--space-3); }
.facts { margin-block-start: var(--space-4); }
.total { margin-block-start: var(--space-3); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.total__name { margin-block-start: var(--space-1); font-size: var(--type-1); color: var(--text-2); }
.periods { margin-block: var(--space-5) var(--space-3); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.under { margin-block-start: var(--space-4); }
@media (max-width: 640px) { .total { font-size: var(--type-5); } }
</style>
