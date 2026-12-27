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
 * The server answers with one entry per *subject* — a company, a figure, a scope member and a
 * period type together — each carrying the periods budgeted on it and, where the subject is
 * budgeted by month or quarter, the fiscal year those periods sit in. The screen keeps that
 * nesting rather than flattening it, because the year block is about the subject and not about
 * any one of its periods, and a flat list would have to either repeat it or drop it.
 *
 * The year's `forecast` is a run rate, not a forecast of trading. Its own sentence says so and
 * is printed under the figure; the chip beside it says `estimated` in the same breath.
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import MoneyText from '../components/MoneyText.vue';
import VarianceText from '../components/VarianceText.vue';
import ProgressBar from '../components/ProgressBar.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import UiCard from '../components/UiCard.vue';
import { budgets as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatDateTime } from '../lib/format.js';
import { isAvailable } from '../lib/metric.js';

const { t, locale } = useI18n();
const filters = useFilterStore();

const filterOpen = ref(false);

const list = useResource((signal) =>
    api.list({ ...filters.query, currency: filters.currency ?? undefined }, signal),
);

const subjects = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);

/**
 * Tone by status, not by sign.
 *
 * `met` and `on_track` are the two good answers and read the same way; `over` is only ever bad,
 * because the spend direction is the only one that can produce it. `unknown` is grey on purpose
 * — a figure the engine refused is not a warning, it is an absence.
 */
const STATUS_TONE = {
    met: 'positive',
    on_track: 'positive',
    at_risk: 'warning',
    over: 'danger',
    unknown: 'neutral',
};

function subjectLabel(subject) {
    return locale.value === 'ar' ? (subject.measure_label_ar ?? subject.measure_label) : subject.measure_label;
}

/** What the budget is for within the figure, where it does not cover all of it. */
const memberLabel = ({ member_label: en, member_label_ar: ar, company }) => {
    const label = locale.value === 'ar' ? (ar ?? en) : en;

    // A budget for the whole company names it twice.
    return label === company ? null : label;
};

/** The page on which the budget for legal and compliance costs is set and changed. */
const opens = useOpenable();
/** An amount two people agreed on has a version, and the page with all of them where this reader may open it. */
const versionsOf = ({ id, legal_entity_id: entity }) => opens(`/enterprise/budgets/${id}?entity=${entity}`);
const saidIn = ({ number, approved_at: at }) =>
    at ? t('budgets.version', { number, day: formatDate(at.slice(0, 10), locale.value) }) : t('budgets.versionWasThere', { number });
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

/** The share of the plan reached: earned of a plan for revenue, spent of a plan for costs. */
const shareOf = (period) => [period.achievement_percent, period.consumption_percent].find(isAvailable)?.value ?? null;

/** The run-rate sentence, from the first subject that has one: they are all the same text. */
const anyYear = computed(() => {
    for (const entry of subjects.value) {
        const sentence = basis(entry.year?.forecast);
        if (sentence) return sentence;
    }
    return null;
});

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
            <!-- The plan-versus-record warning, before any figure. -->
            <p v-for="warning in meta?.warnings ?? []" :key="warning.code" class="warning">
                {{ bilingual(warning) }}
            </p>

            <StateBlock
                v-if="!subjects.length"
                state="empty"
                :title="t('budgets.emptyTitle')"
                :body="t('budgets.emptyBody')"
            >
                <router-link v-if="mayOpenLegalCosts" :to="LEGAL_COSTS">{{ t('budgets.legalCosts') }}</router-link>
            </StateBlock>

            <div v-else class="subjects">
                <section v-for="(entry, index) in subjects" :key="index" class="subject">
                    <header class="subject__head">
                        <h2 class="subject__name">{{ subjectLabel(entry.subject) }}</h2>
                        <p class="subject__where">
                            <span>{{ entry.subject.company }}</span>
                            <span v-if="memberLabel(entry.subject)">{{ memberLabel(entry.subject) }}</span>
                            <span>{{ t(`budgets.periodType.${entry.subject.period_type}`, {}, entry.subject.period_type) }}</span>
                            <span dir="ltr">{{ entry.subject.currency }}</span>
                            <router-link v-if="isLegalCosts(entry.subject) && mayOpenLegalCosts" :to="LEGAL_COSTS">{{ t('budgets.legalCosts') }}</router-link>
                        </p>
                    </header>

                    <ol class="periods">
                        <li v-for="period in entry.periods" :key="period.id">
                            <UiCard padded>
                                <div class="card__top">
                                    <StatusChip
                                        :tone="STATUS_TONE[period.status] ?? 'neutral'"
                                        :label="t(`budgets.status.${period.status}`, {}, period.status)"
                                    />
                                    <span class="card__period">
                                        <bdi>{{ formatDate(period.period?.start, locale) }}</bdi>
                                        –
                                        <bdi>{{ formatDate(period.period?.end, locale) }}</bdi>
                                    </span>
                                    <span v-if="period.period?.is_complete" class="card__elapsed">
                                        {{ t('budgets.periodComplete') }}
                                    </span>
                                    <span v-else-if="!period.period?.is_future" class="card__elapsed">
                                        {{ t('budgets.daysElapsed', {
                                            elapsed: period.period?.days_elapsed,
                                            total: period.period?.days_total,
                                        }) }}
                                    </span>
                                </div>

                                <dl class="card__figures">
                                    <div class="card__pair">
                                        <dt>{{ t('budgets.planned') }}</dt>
                                        <dd><MoneyText :metric="period.budget" /></dd>
                                    </div>
                                    <div class="card__pair">
                                        <dt>{{ t('budgets.actual') }}</dt>
                                        <dd><MoneyText :metric="period.actual" /></dd>
                                    </div>
                                    <div class="card__pair">
                                        <dt>{{ t('budgets.variance') }}</dt>
                                        <dd><VarianceText :metric="period.variance" :favourable="period.favourable" /></dd>
                                    </div>
                                    <div v-if="period.expected_to_date" class="card__pair">
                                        <dt>{{ t('budgets.expectedToDate') }}</dt>
                                        <dd><MoneyText :metric="period.expected_to_date" /></dd>
                                    </div>
                                </dl>

                                <ProgressBar
                                    v-if="shareOf(period) !== null"
                                    :percent="shareOf(period)"
                                    :tone="STATUS_TONE[period.status] ?? 'brand'"
                                    :label="t('budgets.ofPlan', { percent: shareOf(period) })"
                                />

                                <p v-if="basis(period.expected_to_date)" class="definition">
                                    {{ basis(period.expected_to_date) }}
                                </p>
                                <p v-if="basis(period.actual)" class="definition">{{ basis(period.actual) }}</p>
                                <p v-if="period.version" class="definition">
                                    <router-link v-if="versionsOf(period.version)" :to="versionsOf(period.version)">{{ saidIn(period.version) }}</router-link>
                                    <template v-else>{{ saidIn(period.version) }}</template>
                                </p>
                                <!-- The owner's own words, in whatever language they typed
                                     them: `dir="auto"` so an English note inside an Arabic page
                                     does not arrive with its full stop at the front. -->
                                <p v-if="period.note" class="note" dir="auto">{{ period.note }}</p>
                            </UiCard>
                        </li>
                    </ol>

                    <!-- The fiscal year the periods sit in: plan to date, and where a run rate ends it. -->
                    <UiCard
                        v-if="entry.year"
                        :title="t('budgets.yearTitle', { year: entry.year.fiscal_year })"
                        :subtitle="t('budgets.yearSubtitle', {
                            periods: entry.year.periods_budgeted,
                            elapsed: entry.year.days_elapsed,
                            total: entry.year.days_total,
                        })"
                        padded
                    >
                        <dl class="card__figures">
                            <div class="card__pair">
                                <dt>{{ t('budgets.yearPlanned') }}</dt>
                                <dd><MoneyText :metric="entry.year.budget" /></dd>
                            </div>
                            <div class="card__pair">
                                <dt>{{ t('budgets.yearActual') }}</dt>
                                <dd><MoneyText :metric="entry.year.actual_to_date" /></dd>
                            </div>
                            <div class="card__pair">
                                <dt>
                                    {{ t('budgets.yearForecast') }}
                                    <StatusChip tone="warning" :label="t('budgets.runRate')" />
                                </dt>
                                <dd><MoneyText :metric="entry.year.forecast" /></dd>
                            </div>
                            <div class="card__pair">
                                <dt>{{ t('budgets.yearForecastVariance') }}</dt>
                                <dd><VarianceText :metric="entry.year.forecast_variance" :favourable="entry.year.forecast_favourable" /></dd>
                            </div>
                        </dl>

                    </UiCard>
                </section>
            </div>

            <!-- The two sentences every year card would otherwise carry, printed once. A
                 caveat repeated under four cards stops being read after the first. -->
            <div v-if="anyYear" class="footnotes">
                <p class="definition">{{ anyYear }}</p>
                <p class="definition">{{ t('budgets.yearPartial') }}</p>
            </div>

            <p v-if="meta?.synced_at" class="synced">
                {{ t('budgets.synced', { at: formatDateTime(meta.synced_at, locale) }) }}
            </p>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.warning {
    margin: 0 0 var(--space-3);
    padding: var(--space-3) var(--space-4);
    border: 1px solid var(--border);
    border-inline-start: 3px solid var(--warning-text);
    border-radius: var(--radius-sm);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
    background: var(--surface-sunken);
}

.subjects {
    display: grid;
    gap: var(--space-5);
    margin-bottom: var(--space-4);
}

.subject__head {
    padding-bottom: var(--space-2);
    border-bottom: 1px solid var(--border);
    margin-bottom: var(--space-3);
}

.subject__name {
    margin: 0;
    font-size: var(--type-3);
    font-weight: 500;
}

.subject__where {
    margin: var(--space-1) 0 0;
    font-size: var(--type-1);
    color: var(--text-muted);
    display: flex;
    flex-wrap: wrap;
    column-gap: var(--space-3);
}

.periods {
    list-style: none;
    margin: 0 0 var(--space-3);
    padding: 0;
    display: grid;
    gap: var(--space-3);
}

.card__top {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
}

.card__period {
    font-size: var(--type-1);
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}

.card__elapsed {
    font-size: var(--type-0);
    color: var(--text-subtle);
    margin-inline-start: auto;
}

.card__figures {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
    gap: var(--space-3) var(--space-5);
    margin: var(--space-3) 0;
}

.card__pair {
    margin: 0;
}

.card__pair dt {
    font-size: var(--type-0);
    color: var(--text-muted);
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
}

.card__pair dd {
    margin: var(--space-1) 0 0;
    font-size: var(--type-3);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}

.definition {
    margin: var(--space-2) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}

.note {
    margin: var(--space-2) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
}

.footnotes {
    margin: 0 0 var(--space-3);
    padding-top: var(--space-3);
    border-top: 1px solid var(--border);
}

.synced {
    margin: 0;
    font-size: var(--type-0);
    color: var(--text-subtle);
}
</style>
