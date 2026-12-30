<script setup>
/*
 * What legal and compliance costs were meant to come to in a year, what the books say they came to so
 * far, and what is still to be paid.
 *
 * Every set of books has a budget of its own. What is still to be paid stands on the legal register for
 * the company as a whole, so it is said once beneath them and added to none.
 */
import { computed, ref, watch } from 'vue';
import DataTable from '../../../DataTable.vue';
import FigureText from '../../../ui/FigureText.vue';
import FigureValue from '../../../FigureValue.vue';
import FoldedPart from '../../FoldedPart.vue';
import ListNotes from '../../ListNotes.vue';
import ProgressBar from '../../../ProgressBar.vue';
import ResourceState from '../../../ResourceState.vue';
import Sheet from '../../../layout/Sheet.vue';
import SheetPart from '../../../layout/SheetPart.vue';
import StatusChip from '../../../StatusChip.vue';
import UiButton from '../../../UiButton.vue';
import UiSelect from '../../../UiSelect.vue';
import { budgets, compliance as api } from '../../../../api/endpoints.js';
import { isolateFigures } from '../../../figureText.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useAuthStore } from '../../../../stores/auth.js';
import { useOpenable } from '../../../../composables/useOpenable.js';
import { useI18n } from '../../../../i18n/index.js';
import { budgetAmount, budgetFields, budgetHeld, budgetPayload } from '../../../../lib/complianceForms.js';
import { formatBucket, formatDate } from '../../../../lib/format.js';
import { isAvailable } from '../../../../lib/metric.js';
import { formatPercent } from '../../../../lib/money.js';

const props = defineProps({
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
});

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const auth = useAuthStore();
const word = (key, values) => t(`legal.compliance.cost.budget.${key}`, values);
const maySet = computed(() => auth.can('targets.manage'));

/** The year somebody chose. The server says which one it is until then. */
const chosen = ref(null);
watch(() => props.entity, () => { chosen.value = null; });

const budget = useEntityResource((entity, signal) => api.costBudget(entity, { year: chosen.value }, signal), () => [props.version, chosen.value].join());
const answer = computed(() => budget.data.value?.data);
const years = computed(() => (budget.data.value?.meta.years ?? []).map((year) => ({ value: year, label: String(year) })));

const STATUS_TONE = { on_track: 'positive', at_risk: 'warning', over: 'danger' };

const spentOf = (metric) => ({ key: 'spent', label: word('spent'), metric });
const figuresOf = ({ year }) => [
    { key: 'planned', label: word('planned'), metric: year.budget },
    spentOf(year.actual_to_date),
    { key: 'left', label: word('left'), metric: year.remaining },
];
/** How much of it is gone, or null where that is not known. */
function goneOf({ year, set, periods }) {
    if (!isAvailable(year.consumption_percent)) return null;
    const percent = Number(year.consumption_percent.value);

    return {
        percent: year.consumption_percent.value,
        tone: percent >= 100 ? 'danger' : percent >= ((set ?? periods.find((one) => one.version))?.alert_at_percent ?? 100) ? 'warning' : 'brand',
        said: word('gone', { share: formatPercent(year.consumption_percent.value, { locale: locale.value }) }),
    };
}
/** What two people agreed on has a version, and is changed by another one, where this reader may write one. */
const versionOf = ({ periods }) => periods.findLast((one) => one.version)?.version ?? null;
const pageOf = ({ id, legal_entity_id: entity }) => opens(`/enterprise/budgets/${id}?entity=${entity}`);
const saidIn = ({ number, approved_at: at }) => (at ? t('budgets.version', { number, day: formatDate(at.slice(0, 10), locale.value) }) : t('budgets.versionWasThere', { number }));
const owed = computed(() => ({
    key: 'owed',
    label: word('owed', { date: formatDate(answer.value.expected.to, locale.value) }),
    metric: answer.value.expected.amount,
    note: answer.value.expected.count > 0 ? tn('legal.compliance.cost.budget.entries', answer.value.expected.count) : null,
}));

const months = computed(() => [
    { key: 'month', label: word('month'), primary: true },
    { key: 'budget', label: word('planned'), numeric: true },
    { key: 'actual', label: word('spent'), numeric: true },
    { key: 'status', label: t('legal.compliance.report.status') },
    ...(maySet.value ? [{ key: 'do', label: t('legal.compliance.actions') }] : []),
]);

/** `set` is what is written down already, or null for the first one. */
const write = (book, set = null) => props.actions.ask({
    title: word(set ? 'change' : 'setFor', { year: answer.value.year }),
    about: book.company.name,
    note: word('setNote'),
    fields: budgetFields(t, set?.cadence),
    held: budgetHeld(set, book.currency),
    save: (values) => {
        const written = { ...budgetPayload(values), companies: [book.company.id] };
        if (set) return set.via === 'plan' ? budgets.updatePlan(set.id, written) : budgets.update(set.id, written);
        const { measure, scope, member_key: member } = answer.value.subject;

        return budgets.create({
            ...written, company_id: book.company.id, measure, scope, member_key: member,
            period_type: 'year', period_start: `${answer.value.year}-01-01`,
        });
    },
    // A plan leaves alone the months somebody changed by hand, and that has to be said.
    done: (saved) => (saved.meta?.kept?.length > 0 ? tn('legal.compliance.cost.budget.kept', saved.meta.kept.length) : null),
});
const changeMonth = (book, month) => props.actions.ask({
    title: word('changeMonth', { month: formatBucket(month.period.start, 'month', locale.value, { long: true }) }),
    about: book.company.name,
    fields: [budgetAmount(t, 'amountMonth')],
    held: budgetHeld(month.set_in, book.currency),
    save: (values) => budgets.update(month.id, { ...budgetPayload(values), companies: [book.company.id] }),
});
const remove = (book, set) => props.actions.ask({
    title: word('remove'),
    about: `${book.company.name} ${answer.value.year}`,
    note: word('removeNote'),
    fields: [],
    save: () => (set.via === 'plan' ? budgets.removePlan : budgets.remove)(set.id, { companies: [book.company.id] }),
    saveLabel: word('remove'),
    danger: true,
});
</script>

<template>
  <Sheet :title="word('title')" :notes="[word('about')]">
    <template v-if="years.length > 0" #acts>
      <UiSelect class="year" :model-value="answer.year" :options="years" :aria-label="word('year')" @update:model-value="chosen = Number($event)" />
    </template>
    <SheetPart>
    <ResourceState :resource="budget" :rows="3">
      <div class="budget">
        <div v-for="book in answer.books" :key="book.company.id" class="budget__book">
          <h3 v-if="answer.books.length > 1" class="budget__whose"><bdi>{{ book.company.name }}</bdi></h3>

          <template v-for="one in book.budgets" :key="one.periods[0].id">
            <dl class="budget__figures"><div v-for="part in figuresOf(one)" :key="part.key"><dt>{{ part.label }}</dt><dd :class="{ budget__why: !isAvailable(part.metric) }"><FigureText :metric="part.metric" kind="money" reason /></dd></div></dl>
            <div v-if="goneOf(one)">
              <ProgressBar :percent="goneOf(one).percent" :tone="goneOf(one).tone" :label="goneOf(one).said" />
              <p class="budget__line">{{ isolateFigures(goneOf(one).said) }}</p>
            </div>
            <p v-if="versionOf(one)" class="budget__line">
              <router-link v-if="pageOf(versionOf(one))" :to="pageOf(versionOf(one))">{{ saidIn(versionOf(one)) }}</router-link>
              <template v-else>{{ saidIn(versionOf(one)) }}</template>
            </p>
            <p v-if="one.set?.note" class="budget__line" dir="auto">{{ one.set.note }}</p>
            <FoldedPart v-if="one.periods.length > 1" :label="word('byMonth')">
              <DataTable :columns="months" :rows="one.periods">
                <template #cell-month="{ row }">{{ formatBucket(row.period.start, 'month', locale, { long: true }) }}</template>
                <template #cell-budget="{ value }"><FigureValue :metric="value" /></template>
                <template #cell-actual="{ value }"><FigureValue :metric="value" /></template>
                <template #cell-status="{ value }"><StatusChip :tone="STATUS_TONE[value] ?? 'neutral'" :label="t(`budgets.status.${value}`)" /></template>
                <template #cell-do="{ row }"><UiButton v-if="!row.version" size="sm" variant="ghost" @click="changeMonth(book, row)">{{ t('legal.compliance.revise') }}</UiButton></template>
              </DataTable>
            </FoldedPart>
            <div v-if="maySet && one.set" class="budget__do">
              <UiButton size="sm" @click="write(book, one.set)">{{ word('change') }}</UiButton>
              <UiButton size="sm" variant="ghost" @click="remove(book, one.set)">{{ word('remove') }}</UiButton>
            </div>
          </template>

          <template v-if="book.budgets.length === 0">
            <dl class="budget__figures"><div><dt>{{ spentOf(book.spent).label }}</dt><dd :class="{ budget__why: !isAvailable(book.spent) }"><FigureText :metric="book.spent" kind="money" reason /></dd></div></dl>
            <p class="budget__line">{{ word('none', { year: answer.year }) }}</p>
            <div v-if="maySet" class="budget__do"><UiButton size="sm" @click="write(book)">{{ word('set') }}</UiButton></div>
          </template>

          <p v-if="!book.has_accounts" class="budget__line">
            <router-link v-if="opens('/admin/accounts')" :to="{ path: '/admin/accounts', query: { side: 'expenses', company: book.company.id } }">{{ word('giveAccounts') }}</router-link>
            <template v-else>{{ word('askForAccounts') }}</template>
          </p>
        </div>

        <div v-if="answer.expected">
          <dl class="budget__figures"><div><dt>{{ owed.label }}</dt><dd :class="{ budget__why: !isAvailable(owed.metric) }"><FigureText :metric="owed.metric" kind="money" reason /></dd><dd v-if="owed.note" class="budget__why">{{ owed.note }}</dd></div></dl>
          <ListNotes :notes="answer.expected.left_out.map((one) => one[locale])" />
        </div>
        <p v-if="answer.note" class="budget__line">{{ isolateFigures(answer.note[locale]) }}</p>
      </div>
    </ResourceState>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.year { width: auto; min-width: 6.5rem; }
.budget, .budget__book { display: grid; gap: var(--space-3); }
.budget__figures { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-7); margin: 0; }
.budget__figures dt { font-size: var(--type-1); color: var(--text-2); }
.budget__figures dd { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); color: var(--text); }
.budget__figures dd.budget__why { max-inline-size: 46rem; font-size: var(--type-1); line-height: var(--leading-read); font-weight: var(--weight-text); color: var(--text-2); }
.budget__whose { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.budget__line { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.budget__do { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
