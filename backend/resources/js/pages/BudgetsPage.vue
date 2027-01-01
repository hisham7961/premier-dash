<script setup>
/*
 * Budgets and variance — V3 §37.
 *
 * A budget is the owner's plan, typed by them. An actual is a measurement. The platform keeps
 * those two apart everywhere, and the warning the engine attaches to every answer says why:
 * *"Budget figures are this platform's own management plan. They are never written to Odoo and
 * are never added to an accounting figure."* That sentence is printed, not summarised.
 *
 * Variance is signed and favourability is separate from sign, because they are different
 * questions. Spending 10% under an expense budget is a negative variance and good news; earning
 * 10% under a revenue budget is also negative and is not. The server decides which, from the
 * measure's own direction, and the screen never infers it from the arithmetic.
 *
 * `expected_to_date` is what makes a mid-period figure readable: a month that is half gone and
 * 50% spent is on plan, and a bare "50% consumed" says nothing about whether that is early or
 * late.
 *
 * ## The shape
 *
 * The server answers with one entry per *subject*, a company, a figure, a scope member and a period type together, each
 * with the periods budgeted on it and the fiscal year they sit in. The page asks where the year is going: the plan that
 * is behind leads, or the first where none is, with where its year ends at this rate and how far that is from the plan;
 * under it each period against its own plan. Beside it stands every period that is over or at risk, of any plan. The
 * other plans follow in the same order, one tile each.
 *
 * The year's `forecast` is a run rate, not a forecast of trading. Its own sentence says so and
 * is printed under the figures.
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import VarianceText from '../components/VarianceText.vue';
import StateBlock from '../components/StateBlock.vue';
import FigureText from '../components/ui/FigureText.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import NeedsYou from '../components/layout/NeedsYou.vue';
import PlanPeriods from '../components/planning/PlanPeriods.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import { budgets as api } from '../api/endpoints.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useOpenable } from '../composables/useOpenable.js';
import { whyMissing } from '../lib/figureNotes.js';
import { useI18n } from '../i18n/index.js';
import { inOneLine } from '../lib/bilingual.js';
import { formatDateRange, formatDateTime } from '../lib/format.js';

const { t, locale } = useI18n();
const filters = useFilterStore();

const filterOpen = ref(false);

const list = useResource((signal) =>
    api.list({ ...filters.query, currency: filters.currency ?? undefined }, signal),
);

const subjects = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);

/** What is planned, in the reader's language. */
function subjectLabel(subject) {
    return locale.value === 'ar' ? (subject.measure_label_ar ?? subject.measure_label) : subject.measure_label;
}

/** Where every plan is of one company, the bar names it already. */
const { showCompanyChips } = useCompanyChips();
const isOneCompany = computed(() => new Set(subjects.value.map(({ subject }) => subject.company_id)).size === 1);

/** What the budget is for within the figure, where it does not cover all of it. */
const memberLabel = ({ scope, member_label: en, member_label_ar: ar, company }) => {
    const label = locale.value === 'ar' ? (ar ?? en) : en;

    // A budget for the whole company names it twice, once by its short name and once as it is registered.
    return scope === 'company' || label === company ? null : label;
};

/** Several budgets of the same figure are told apart by what they are for, so it stands in the name and not under it. */
const calledOf = (subject) => inOneLine([subjectLabel(subject), memberLabel(subject), isOneCompany.value && !showCompanyChips.value ? null : subject.company], locale.value);

/** The page on which the budget for legal and compliance costs is set and changed. */
const opens = useOpenable();
const LEGAL_COSTS = '/legal/controls/legal_cost_forecast';
const mayOpenLegalCosts = computed(() => opens(LEGAL_COSTS) !== null);
const isLegalCosts = ({ scope, member_key: member }) => scope === 'expense_category' && member === 'legal_and_compliance';

function bilingual(block) {
    if (!block) return null;
    if (typeof block === 'string') return block;
    return locale.value === 'ar' ? (block.message_ar ?? block.ar ?? block.message) : (block.message ?? block.en);
}

/** A figure's own sentence about how it was arrived at, in the reader's language. */
function basis(metric) {
    if (!metric) return null;
    return locale.value === 'ar' ? (metric.basis_ar ?? metric.basis) : metric.basis;
}

const inWords = (label, year) => inOneLine([label, year === null || year === undefined ? null : String(year)], locale.value);
/*
 * What one plan answers. Where its periods sit in a fiscal year, that is where the year ends at this rate and how far
 * from the plan that is; without one it is what the last of its periods came to.
 */
function readingOf(entry) {
    const { year } = entry;
    const last = entry.periods.at(-1) ?? {};
    const [metric, far, isWelcome] = year ? [year.forecast, year.forecast_variance, year.forecast_favourable] : [last.actual ?? null, last.variance ?? null, last.favourable ?? null];

    return {
        metric, far, isWelcome,
        period: year ? inWords(t('budgets.yearForecast'), year.fiscal_year) : inWords(t('budgets.actual'), last.period ? formatDateRange(last.period.start, last.period.end, locale.value) : null),
        facts: year ? [
            { key: 'planned', label: t('budgets.yearPlanned'), metric: year.budget },
            { key: 'actual', label: t('budgets.yearActual'), metric: year.actual_to_date },
        ] : [{ key: 'planned', label: t('budgets.planned'), metric: last.budget ?? null }],
        said: year ? t('budgets.yearSubtitle', { periods: year.periods_budgeted, elapsed: year.days_elapsed, total: year.days_total }) : null,
        whose: [
            t(`budgets.periodType.${entry.subject.period_type}`, {}, entry.subject.period_type),
        ].filter(Boolean),
    };
}

/** The plan that is behind comes first; among the others the order of the server holds. */
const isBehind = ({ status }) => status === 'over' || status === 'at_risk';
/** Of a period nobody could judge it is not known whether it is past its plan, so nobody is told that none is. */
const isUncertain = computed(() => subjects.value.some(({ periods }) => periods.some(({ status, period }) => status === 'unknown' && !period?.is_future)));
const plans = computed(() => [...subjects.value]
    .sort((a, b) => Number(b.periods.some(isBehind)) - Number(a.periods.some(isBehind)))
    .map((entry) => ({ entry, name: calledOf(entry.subject), alone: alone(entry), ...readingOf(entry) })));
const behind = computed(() => plans.value.flatMap(({ entry, name }) => entry.periods.filter(isBehind).map((one) => ({
    key: one.id,
    kind: name,
    figure: { metric: one.variance },
    title: inOneLine([t(`budgets.status.${one.status}`, {}, one.status), formatDateRange(one.period?.start, one.period?.end, locale.value)], locale.value),
}))));

/*
 * How a year was arrived at is said in sentences. Those that every plan shares stand once at the foot; what is true of one plan alone stands
 * with that plan, and what the notes of its periods say already is not said a second time. A sentence that comes again and again in one text
 * ("nobody has looked at it yet") belongs to the one before it and goes or stays with that.
 */
const ownSentences = (text) => String(text ?? '').split(/(?<=[.\u061f!])\s+(?=[^\d\s])/u).filter(Boolean);
const yearsSaid = computed(() => subjects.value.map((entry) => ownSentences(basis(entry.year?.forecast))).filter((said) => said.length > 0));
const shared = computed(() => (yearsSaid.value.length === 0 ? [] : yearsSaid.value[0].filter((one) => yearsSaid.value.every((said) => said.includes(one)))));
function alone(entry) {
    const all = ownSentences(basis(entry.year?.forecast));
    const told = new Set([...shared.value, ...entry.periods.flatMap((one) => [...ownSentences(basis(one.actual)), ...ownSentences(basis(one.expected_to_date))])]);
    const kept = [];
    all.forEach((one, at) => { kept[at] = !told.has(one) || (at > 0 && kept[at - 1] && all.filter((other) => other === one).length > 1); });

    return all.filter((_, at) => kept[at]).join(' ') || null;
}

onMounted(() => list.load());
watch(() => filters.analyticsQuery, () => list.load(), { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader
            :title="t('budgets.title')"
            :subtitle="t('budgets.subtitle')"
            show-range
            @open-filters="filterOpen = true"
        />

        <StateBlock v-if="list.state.value !== 'ready'" :state="list.state.value" :rows="4" @retry="list.load()" />

        <template v-else>
            <!--
                What a budget figure is, before any of them is read: this platform's own management plan and never a
                posting. It changes the meaning of every figure below, so it stands in sight, in one line.
            -->
            <NoteLine :notes="(meta?.warnings ?? []).map(bilingual)" marked />

            <StateBlock
                v-if="!subjects.length"
                state="empty"
                :title="t('budgets.emptyTitle')"
                :body="t('budgets.emptyBody')"
            >
                <router-link v-if="mayOpenLegalCosts" :to="LEGAL_COSTS">{{ t('budgets.legalCosts') }}</router-link>
            </StateBlock>

            <template v-else>
                <LeadArea :label="plans[0].name" :period="plans[0].period" :metric="plans[0].metric" :facts="plans[0].facts" :form="behind.length > 1 ? null : 'bay'" :reach="behind.length ? 132 : 88" :rows="[260, 0]">
                    <template #acts>
                        <OpenableLink v-if="isLegalCosts(plans[0].entry.subject) && mayOpenLegalCosts" :to="LEGAL_COSTS">{{ t('budgets.legalCosts') }}</OpenableLink>
                    </template>
                    <template #change><span class="far">{{ t('budgets.yearForecastVariance') }}</span> <VarianceText :metric="plans[0].far" :favourable="plans[0].isWelcome" /></template>
                    <PlanPeriods :entry="plans[0].entry" :label="plans[0].name" :more="[plans[0].alone, inOneLine(plans[0].whose, locale), plans[0].said]" :decimals="meta?.currency_decimals ?? 3" />
                    <template #beside="{ grips }">
                        <NeedsYou :grips="behind.length > 1 ? null : grips" :title="t('budgets.behind')" :items="behind" :nothing="t(isUncertain ? 'budgets.status.unknown' : 'budgets.nothingBehind')" :unsure="isUncertain" />
                    </template>
                </LeadArea>

                <TileGrid v-if="plans.length > 1">
                    <Tile v-for="(plan, index) in plans.slice(1)" :key="index" :title="plan.name" :period="plan.period" :wide="6">
                        <template #acts>
                            <OpenableLink v-if="isLegalCosts(plan.entry.subject) && mayOpenLegalCosts" :to="LEGAL_COSTS">{{ t('budgets.legalCosts') }}</OpenableLink>
                        </template>
                        <p class="plan__figure big"><FigureText :metric="plan.metric" reason /></p>
                        <p class="plan__far"><span class="far">{{ t('budgets.yearForecastVariance') }}</span> <VarianceText :metric="plan.far" :favourable="plan.isWelcome" /></p>
                        <dl class="plan__facts"><div v-for="fact in plan.facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><FigureText :metric="fact.metric" /></dd></div></dl>
                        <PlanPeriods :entry="plan.entry" :label="plan.name" :more="[...whyMissing(plan.facts, { t, locale }, [plan.metric]), plan.alone, inOneLine(plan.whose, locale), plan.said]" :decimals="meta?.currency_decimals ?? 3" />
                    </Tile>
                </TileGrid>
            </template>

            <!-- The two sentences every year card would otherwise carry, printed once. A
                 caveat repeated under four cards stops being read after the first. -->
            <NoteLine v-if="yearsSaid.length" :notes="[shared.join(' '), t('budgets.yearPartial')].filter(Boolean)" marked />

            <p v-if="meta?.synced_at" class="synced">
                {{ t('budgets.synced', { at: formatDateTime(meta.synced_at, locale) }) }}
            </p>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.far { color: var(--text-2); font-size: var(--type-1); }
.plan__figure { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
@media (min-width: 720px) { .plan__figure { font-size: var(--type-6); } }
.plan__far { margin: var(--space-1) 0 var(--space-4); }
.plan__facts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0 0 var(--space-4); }
.plan__facts dt { color: var(--text-3); font-size: var(--type-0); }
.plan__facts dd { margin: 0; }
.synced { margin: 0; color: var(--text-3); font-size: var(--type-0); }
</style>
