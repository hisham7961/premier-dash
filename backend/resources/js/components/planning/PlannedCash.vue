<script setup>
/*
 * Money somebody expects before any document shows it: entered by hand, and in the forecast once it is
 * approved.
 *
 * A plan is answered here or in the list of approvals, and it is one request either way. What was
 * refused, taken back or has passed is folded away and can still be read.
 */
import { computed, onMounted } from 'vue';
import CompanyChip from '../CompanyChip.vue';
import LegalDialog from '../legal/LegalDialog.vue';
import MoneyText from '../MoneyText.vue';
import ResourceState from '../ResourceState.vue';
import RowList from '../legal/RowList.vue';
import UiButton from '../UiButton.vue';
import UiCard from '../UiCard.vue';
import WaitingRequest from './WaitingRequest.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { cashFlow as api } from '../../api/endpoints.js';
import { formatDate, formatDateRange } from '../../lib/format.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyChips } from '../../composables/companyChips.js';
import { useDialog } from '../../composables/useDialog.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useResource } from '../../composables/useResource.js';

const props = defineProps({
    /** The statement on the page: its first day, the plans it leaves out and the taxes a plan may pay. */
    statement: { type: Object, required: true },
});
/** Something is counted now that was not, or no longer. */
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const filters = useFilterStore();
const { showCompanyChips } = useCompanyChips();

const plans = useResource((signal) => api.plans(signal));
const meta = computed(() => plans.data.value?.meta ?? {});
const mayPlan = computed(() => meta.value.permissions?.['finance.plan_cash'] === true);

const dialog = useDialog(changed);

function changed() {
    plans.load();
    emit('changed');
}
onMounted(() => plans.load());

/* ── What is planned ────────────────────────────────────────────────────────────────────── */

const TONES = { proposed: 'info', approved: 'positive', rejected: 'danger', withdrawn: 'neutral' };

/** A plan that says which tax it pays is left out where the statement counts that tax, and says so. */
const leftOut = computed(() => new Map((props.statement.inputs?.planning_assumptions?.approved ?? [])
    .filter(({ placement }) => placement === 'counted_as_a_tax')
    .map((plan) => [plan.id, inLocale(plan, 'why', locale.value)])));

const day = (at) => formatDate(at, locale.value);
const rows = computed(() => (plans.data.value?.data ?? []).map((plan) => ({
    key: plan.id,
    plan,
    name: plan.label,
    about: [
        t(plan.direction === 'inflow' ? 'cashFlow.planned.in' : 'cashFlow.planned.out', { when: day(plan.expected_on) }),
        leftOut.value.get(plan.id),
        plan.decided_at && t(`legal.approval.closed.${plan.status}${plan.decided_by ? '' : 'Plain'}`, { who: asWritten(plan.decided_by), when: day(plan.decided_at) }),
    ],
    quote: plan.note,
    state: t(`cashFlow.status.${plan.status}`),
    tone: TONES[plan.status],
})));

const isAhead = ({ expected_on: on }) => on >= (props.statement.horizon?.as_of ?? '');
const waits = computed(() => rows.value.filter(({ plan }) => plan.status === 'proposed'));
const counted = computed(() => rows.value.filter(({ plan }) => plan.status === 'approved' && isAhead(plan)));
const over = computed(() => rows.value.filter((row) => !waits.value.includes(row) && !counted.value.includes(row)));

/* ── What the reader does about it ──────────────────────────────────────────────────────── */

const answerTo = (plan) => (how, said) => api.decidePlan(plan.id, {
    status: { approved: 'approved', refused: 'rejected', withdrawn: 'withdrawn' }[how],
    ...said,
});

const takeOut = (plan) => dialog.ask({
    title: t('cashFlow.planned.takeOut'),
    action: t('cashFlow.planned.takeOut'),
    body: asWritten(plan.label),
    send: () => api.decidePlan(plan.id, { status: 'withdrawn' }),
    said: t('cashFlow.planned.takenOut'),
});

/** The companies on view, which are the ones a plan can be entered for. */
const companies = computed(() => auth.companies.filter(({ id }) => filters.companies.length === 0 || filters.companies.includes(id)));

/** The taxes on this page that a plan of one company may be the payment of. */
const taxesOf = (company) => (auth.can('legal.view') ? props.statement.inputs?.taxes?.items ?? [] : [])
    .filter((tax) => String(tax.company_id) === String(company));

function enter() {
    const [first, ...others] = companies.value;
    const of = (values) => values.company ?? first?.id;
    const currencies = [...new Set(companies.value.map((company) => company.currency_code))];

    dialog.ask({
        title: t('cashFlow.planned.add'),
        action: t('cashFlow.planned.send'),
        body: t(meta.value.needs_somebody_else ? 'cashFlow.planned.waitsForSomebodyElse' : 'cashFlow.planned.waits'),
        fields: [
            ...(others.length > 0 ? [{ key: 'company', type: 'choice', label: t('cashFlow.planned.company'), required: true, options: companies.value.map(({ id, name }) => ({ value: String(id), label: name })) }] : []),
            { key: 'direction', type: 'choice', label: t('cashFlow.planned.direction'), required: true, options: ['inflow', 'outflow'].map((way) => ({ value: way, label: t(`cashFlow.planned.${way}`) })) },
            { key: 'label', type: 'text', label: t('cashFlow.planned.label'), required: true, wide: true },
            { key: 'amount', type: 'money', label: t('cashFlow.planned.amount'), required: true, currency: 'amount_currency', startCurrency: currencies.length === 1 ? currencies[0] : '' },
            { key: 'expected_on', type: 'date', label: t('cashFlow.planned.on'), required: true },
            {
                key: 'pays_for', type: 'choice', label: t('cashFlow.planned.tax'), hint: t('cashFlow.planned.taxHint'), placeholder: t('cashFlow.planned.noTax'), wide: true,
                when: (values) => values.direction === 'outflow' && taxesOf(of(values)).length > 0,
                options: (values) => taxesOf(of(values)).map((tax) => ({
                    value: tax.key,
                    label: t('cashFlow.tax.named', {
                        what: t('cashFlow.tax.item', { tax: inLocale(tax, 'label', locale.value), place: inLocale(tax, 'place', locale.value) }),
                        period: formatDateRange(tax.period.from, tax.period.to, locale.value),
                    }),
                })),
            },
            { key: 'note', type: 'long', label: t('cashFlow.planned.note') },
        ],
        send: (body) => api.plan({ company: first?.id, ...body }),
        said: t('cashFlow.planned.sent'),
    });
}
</script>

<template>
  <UiCard :title="t('cashFlow.assumptionsTitle')" :subtitle="t('cashFlow.assumptionsSubtitle')" padded>
    <template v-if="mayPlan" #actions>
      <UiButton size="sm" @click="enter">{{ t('cashFlow.planned.add') }}</UiButton>
    </template>

    <ResourceState :resource="plans" :rows="2">
      <p v-if="rows.length === 0" class="none">{{ t('cashFlow.noAssumptions') }} <template v-if="mayPlan">{{ t('cashFlow.planned.hint') }}</template></p>

      <RowList v-if="waits.length + counted.length > 0" bare :rows="[...waits, ...counted]">
        <template #within="{ row }">
          <CompanyChip v-if="showCompanyChips" :company-id="row.plan.company_id" size="sm" class="whose" />
          <WaitingRequest v-if="row.plan.waiting" :waiting="row.plan.waiting" :send="answerTo(row.plan)" :dialog="dialog" class="asked" @changed="changed" />
          <p v-if="row.plan.decision_note" class="said"><bdi>{{ row.plan.decision_note }}</bdi></p>
        </template>
        <template #aside="{ row }"><MoneyText class="amount" :value="row.plan.amount" :currency="row.plan.currency" :decimals="row.plan.currency_decimals" /></template>
        <template #acts="{ row }">
          <UiButton v-if="mayPlan && row.plan.status === 'approved'" size="sm" variant="ghost" @click="takeOut(row.plan)">{{ t('cashFlow.planned.takeOut') }}</UiButton>
        </template>
      </RowList>

      <details v-if="over.length > 0" class="over">
        <summary>{{ t('cashFlow.planned.over', { n: over.length }) }}</summary>
        <RowList bare :rows="over">
          <template #within="{ row }">
            <CompanyChip v-if="showCompanyChips" :company-id="row.plan.company_id" size="sm" class="whose" />
            <p v-if="row.plan.decision_note" class="said"><bdi>{{ row.plan.decision_note }}</bdi></p>
          </template>
          <template #aside="{ row }"><MoneyText class="amount" :value="row.plan.amount" :currency="row.plan.currency" :decimals="row.plan.currency_decimals" /></template>
        </RowList>
      </details>

      <p v-if="inLocale(meta, 'local_only', locale)" class="local">{{ inLocale(meta, 'local_only', locale) }}</p>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </UiCard>
</template>

<style scoped>
.none, .local { max-width: 78ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.local { margin-block-start: var(--space-3); font-size: var(--type-1); }
.whose { margin-block: var(--space-1); }
.asked { margin-block-start: var(--space-2); }
.said { max-width: 46rem; margin: var(--space-2) 0 0; padding-inline-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); border-inline-start: 2px solid var(--border-strong); }
.amount { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.over { margin-block-start: var(--space-2); }
.over > summary { width: fit-content; padding-block: var(--space-2); font-size: var(--type-1); color: var(--text-muted); cursor: pointer; }
</style>
