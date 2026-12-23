<script setup>
/*
 * Cash Flow Planning — V3 §35.
 *
 * The one sentence this screen exists to keep saying: **a projected balance is not a bank
 * balance.** The opening figure is the posted ledger's view of cash, which differs from a bank
 * statement by whatever is unreconciled; everything after it is what documents already recorded
 * say will land, not what will actually land. The server states both of those in `strata` and
 * `warnings`, and they are rendered here rather than folded behind a tooltip.
 *
 * Two controls change what the statement *means* rather than how it looks, so they sit above it
 * with their definitions beside them:
 *
 *   - **basis** — confirmed (documents only) or expected (documents plus measured payment
 *     behaviour). Expected is a forecast; confirmed is a schedule.
 *   - **scenario** — conservative, base, optimistic. Shifts the expected timing, never invents
 *     a document.
 *
 * Owner assumptions are separate from both: a planned hire, a planned purchase. They are the
 * owner's own figures, they never touch Odoo, and the statement reports its minimum twice — with
 * and without them — because mixing a measured figure with a typed one and showing one number
 * is how a plan stops being evidence.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../components/AlertBanner.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import TrendChart from '../components/TrendChart.vue';
import DataTable from '../components/DataTable.vue';
import LegalPayments from '../components/legal/LegalPayments.vue';
import ScenarioPayments from '../components/legal/scenario/ScenarioPayments.vue';
import TaxPayments from '../components/legal/tax/TaxPayments.vue';
import UiButton from '../components/UiButton.vue';
import UiCard from '../components/UiCard.vue';
import { cashFlow as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { isolateFigures } from '../components/figureText.js';
import { inLocale } from '../lib/bilingual.js';
import { formatDate, formatDateTime } from '../lib/format.js';
import { refusalsOf } from '../lib/refusals.js';

const { t, tn, locale } = useI18n();
const filters = useFilterStore();
const route = useRoute();
const router = useRouter();

/*
 * A scenario of the compliance simulator laid beside the bills, named in the address. Its payments
 * are rarely due within a month, so the statement then opens on the longest of the presets.
 */
const supposedId = computed(() => (/^\d+$/.test(route.query.scenario ?? '') ? Number(route.query.scenario) : null));

const horizon = ref(supposedId.value === null ? 30 : 90);
const basis = ref('expected');
const scenario = ref('base');

const statement = useResource((signal) =>
    api.statement(
        {
            horizon: horizon.value, basis: basis.value, scenario: scenario.value,
            currency: filters.currency ?? undefined, legal_scenario: supposedId.value ?? undefined,
        },
        signal,
    ),
);

const assumptions = useResource((signal) => api.assumptions({}, signal));

const plan = computed(() => statement.data.value?.data ?? null);
const meta = computed(() => statement.data.value?.meta ?? null);

const presets = computed(() => (meta.value?.horizon_presets ?? [30, 60, 90]).map((days) => ({
    value: days,
    label: t('cashFlow.days', { n: days }),
})));

const bases = computed(() => (meta.value?.bases ?? ['confirmed', 'expected']).map((key) => ({
    value: key,
    label: t(`cashFlow.basis.${key}`, {}, key),
})));

const scenarios = computed(() => (meta.value?.scenarios ?? []).map((key) => ({
    value: key,
    label: t(`cashFlow.scenario.${key}`, {}, key),
})));

/** What the server says of a scenario, of the taxes or of legal costs stands beside them; the rest is about the balance. */
const ABOUT = { scenario: /^a_scenario_/, taxes: /^(tax|recorded_tax)_/, legal: /^legal_costs_/ };
const isAbout = (code, subject) => ABOUT[subject].test(code ?? '');
const sentences = (subject) => (plan.value?.warnings ?? [])
    .filter(({ code }) => (subject === null ? !Object.keys(ABOUT).some((one) => isAbout(code, one)) : isAbout(code, subject)))
    .map((warning) => bilingual(warning) ?? warning.said ?? warning)
    .filter(Boolean);

const warnings = computed(() => sentences(null));
const supposed = computed(() => plan.value?.inputs?.legal_scenario ?? null);
const taxes = computed(() => (plan.value?.inputs?.taxes?.items?.length > 0 ? plan.value.inputs.taxes : null));
const legalCosts = computed(() => (plan.value?.inputs?.legal_costs?.items?.length > 0 ? plan.value.inputs.legal_costs : null));

/** Why the scenario asked for could not be laid in. A statement without it would read as its answer. */
const notLaidIn = computed(() => {
    const { status } = statement.error.value ?? {};
    if (supposedId.value === null || ![404, 422].includes(status)) return [];

    return status === 404 ? [t('cashFlow.supposed.gone')] : refusalsOf(statement.error.value, t, locale.value);
});
const withoutIt = () => router.replace({ query: { ...route.query, scenario: undefined } });

function bilingual(block) {
    if (!block) return null;
    return locale.value === 'ar' ? (block.ar ?? block.en) : block.en;
}

/*
 * The closing balance per bucket, as a line.
 *
 * Only the buckets the balance chain could value are plotted: `BalanceChain` stops at the
 * first flow it cannot value and every closing after it is unavailable, so a line through
 * them would be drawing figures nobody computed.
 *
 * What the comment here used to claim — "the chart says so rather than drawing a line through
 * gaps it invented" — was not true of the code below it. There was no note, and the whole
 * card was behind `v-if="series.length"`: a reader holding part of the finance permissions,
 * which is the case the per-component withholding exists for, got no bucket table at all and
 * so could not see which flow was withheld or in which bucket; and a reader whose chain broke
 * mid-horizon got a chart over the first eleven of thirty buckets under a subtitle naming
 * day thirty. `dropped` is how many the chart leaves out, and `firstUnavailable` is the
 * bucket it stops at and why — both already in the payload, neither previously shown.
 */
const buckets = computed(() => plan.value?.buckets ?? []);

const series = computed(() =>
    buckets.value
        .filter((row) => row.closing?.state === 'ok')
        .map((row) => ({ bucket: row.bucket, value: row.closing.value })),
);

/** How many buckets have no closing balance, and so are not on the line. */
const dropped = computed(() => buckets.value.length - series.value.length);

/** The first bucket the chain could not close, with the engine's own reason for it. */
const firstUnavailable = computed(() => {
    const row = buckets.value.find((bucket) => bucket.closing?.state !== 'ok');
    if (!row) return null;

    return {
        bucket: row.bucket,
        reason: row.closing?.reason ?? null,
    };
});

const bucketColumns = computed(() => [
    { key: 'bucket', label: t('cashFlow.column.on') },
    { key: 'opening', label: t('cashFlow.column.opening'), numeric: true },
    { key: 'inflow', label: t('cashFlow.column.inflow'), numeric: true },
    { key: 'outflow', label: t('cashFlow.column.outflow'), numeric: true },
    { key: 'closing', label: t('cashFlow.column.closing'), numeric: true },
    ...(supposed.value ? [{ key: 'closing_with_assumptions', label: t('cashFlow.closingWithAssumptions'), numeric: true }] : []),
]);

const assumptionRows = computed(() => assumptions.data.value?.data ?? []);

/** A plan that says which tax it pays is left out where the statement counts that tax, and says so. */
const leftOut = computed(() => new Map((plan.value?.inputs?.planning_assumptions?.approved ?? [])
    .filter(({ placement }) => placement === 'counted_as_a_tax')
    .map((row) => [row.id, inLocale(row, 'why', locale.value)])));

const assumptionColumns = computed(() => [
    { key: 'label', label: t('cashFlow.column.assumption') },
    { key: 'direction', label: t('cashFlow.column.direction') },
    { key: 'amount', label: t('cashFlow.column.amount'), numeric: true },
    { key: 'starts_on', label: t('cashFlow.column.starts') },
    { key: 'status', label: t('cashFlow.column.status') },
]);

function reload() {
    statement.load();
    assumptions.load();
}

onMounted(reload);
watch([horizon, basis, scenario, supposedId], () => statement.load());
watch(() => filters.currency, reload);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('cashFlow.title')" :subtitle="t('cashFlow.subtitle')" />

        <!-- The three controls that change what the statement means, each with the server's own
             definition of the setting underneath it. -->
        <UiCard class="controls" padded>
            <div class="controls__row">
                <SegmentedTabs v-model="horizon" :options="presets" :aria-label="t('cashFlow.horizonLabel')" />
                <SegmentedTabs v-model="basis" :options="bases" :aria-label="t('cashFlow.basisLabel')" />
                <SegmentedTabs v-if="scenarios.length" v-model="scenario" :options="scenarios" :aria-label="t('cashFlow.scenarioLabel')" />
            </div>
            <p v-if="meta?.basis_definition" class="definition">{{ bilingual(meta.basis_definition) }}</p>
            <p v-if="meta?.scenario_definition" class="definition">{{ bilingual(meta.scenario_definition) }}</p>
        </UiCard>

        <AlertBanner v-if="notLaidIn.length > 0" :title="t('cashFlow.supposed.cannot')">
            <p v-for="reason in notLaidIn" :key="reason" class="definition">{{ isolateFigures(reason) }}</p>
            <template #actions>
                <UiButton variant="secondary" size="sm" @click="withoutIt">{{ t('cashFlow.supposed.without') }}</UiButton>
            </template>
        </AlertBanner>
        <StateBlock v-else-if="statement.state.value !== 'ready'" :state="statement.state.value" :rows="4" @retry="statement.load()" />

        <template v-else-if="plan">
            <ScenarioPayments
                v-if="supposed"
                class="supposed"
                :supposed="supposed"
                :said="sentences('scenario')"
                :currency="meta?.currency"
                @leave="withoutIt"
            />

            <!-- The answer to the screen's question, set alone: how low does cash go, and when. -->
            <UiCard class="headline" padded>
                <p class="headline__label">{{ t('cashFlow.minimumLabel') }}</p>
                <p class="headline__value">
                    <MoneyText :metric="plan.minimum_cash" signed />
                </p>
                <p class="headline__when">
                    {{ t('cashFlow.minimumOn', { date: formatDate(plan.minimum_on, locale) }) }}
                    {{ t('cashFlow.throughTo', { date: formatDate(plan.horizon?.to, locale) }) }}
                </p>

                <div class="headline__chips">
                    <StatusChip
                        :tone="plan.first_shortfall ? 'danger' : 'positive'"
                        :label="plan.first_shortfall
                            ? t('cashFlow.shortfallOn', { date: formatDate(plan.first_shortfall, locale) })
                            : t('cashFlow.noShortfall')"
                    />
                    <StatusChip
                        v-if="plan.shortfall_only_with_assumptions"
                        tone="warning"
                        :label="t('cashFlow.onlyWithAssumptions')"
                    />
                </div>
            </UiCard>

            <!-- Opening is a ledger balance and says so. This is the warning the engine itself
                 raises; it is not editorial. -->
            <UiCard :title="t('cashFlow.openingTitle')" padded>
                <p class="opening">
                    <MoneyText :metric="plan.opening_cash" />
                </p>
                <!-- The engine raises one caveat per thing it could not see. The first is
                     printed; the rest sit behind a disclosure, because eight orange paragraphs
                     above the figures is a wall a reader learns to scroll past, and the point
                     of a caveat is that it gets read. -->
                <p v-if="warnings.length" class="warning">{{ warnings[0] }}</p>
                <details v-if="warnings.length > 1" class="more">
                    <summary>{{ tn('cashFlow.moreWarnings', warnings.length - 1, { n: warnings.length - 1 }) }}</summary>
                    <p v-for="(warning, index) in warnings.slice(1)" :key="index" class="warning">{{ warning }}</p>
                </details>
                <p v-if="meta?.strata?.actual" class="definition">{{ bilingual(meta.strata.actual) }}</p>
            </UiCard>

            <UiCard :title="t('cashFlow.closingTitle')" padded>
                <dl class="pairs">
                    <div class="pairs__pair">
                        <dt>{{ t('cashFlow.closing') }}</dt>
                        <dd><MoneyText :metric="plan.closing_cash" signed /></dd>
                    </div>
                    <div v-if="plan.has_assumptions" class="pairs__pair">
                        <dt>{{ t('cashFlow.closingWithAssumptions') }}</dt>
                        <dd><MoneyText :metric="plan.closing_cash_with_assumptions" signed /></dd>
                    </div>
                    <div v-if="plan.has_assumptions" class="pairs__pair">
                        <dt>{{ t('cashFlow.minimumWithAssumptions') }}</dt>
                        <dd><MoneyText :metric="plan.minimum_cash_with_assumptions" signed /></dd>
                    </div>
                </dl>
            </UiCard>

            <!--
                The chart and the per-bucket table are two things, and only the chart depends
                on there being a closing balance to plot. One `v-if` over both used to take
                the table away with the line, which is backwards: the table is where the
                engine's refusals are, so the less the chart can draw the more the table is
                worth reading.
            -->
            <UiCard
                v-if="buckets.length"
                :title="t('cashFlow.shortfallChartTitle')"
                :subtitle="t('cashFlow.chartPeriod', {
                    from: formatDate(plan.horizon?.as_of, locale),
                    to: formatDate(plan.horizon?.to, locale),
                })"
                padded
            >
                <TrendChart
                    v-if="series.length"
                    :points="series"
                    :currency="meta?.currency"
                    :decimals="plan.minimum_cash?.decimals ?? 3"
                    :grain="plan.horizon?.grain"
                    :label="t('cashFlow.closing')"
                />

                <!--
                    The subtitle above names the whole horizon. Where the line stops short of
                    it, the reader is told where and why, rather than being shown a complete-
                    looking shorter chart.
                -->
                <p v-if="dropped > 0" class="t-body-sm cash__truncated">
                    {{ tn('cashFlow.bucketsWithoutClosing', dropped, {
                        n: dropped,
                        bucket: formatDate(firstUnavailable?.bucket, locale),
                        reason: t(`metric.reason.${firstUnavailable?.reason}`, {}, t('metric.unavailable')),
                    }) }}
                </p>

                <DataTable :columns="bucketColumns" :rows="buckets" row-key="bucket">
                    <template #cell-bucket="{ row }">
                        <bdi>{{ formatDate(row.bucket, locale) }}</bdi>
                    </template>
                    <template #cell-opening="{ row }"><MoneyText :metric="row.opening" signed /></template>
                    <template #cell-inflow="{ row }"><MoneyText :metric="row.inflow" /></template>
                    <template #cell-outflow="{ row }"><MoneyText :metric="row.outflow" /></template>
                    <template #cell-closing="{ row }"><MoneyText :metric="row.closing" signed /></template>
                    <template #cell-closing_with_assumptions="{ row }"><MoneyText :metric="row.closing_with_assumptions" signed /></template>
                </DataTable>
            </UiCard>

            <TaxPayments v-if="taxes" :taxes="taxes" :said="sentences('taxes')" />
            <LegalPayments v-if="legalCosts" :costs="legalCosts" :said="sentences('legal')" />

            <!-- Owner assumptions, kept visibly apart from everything measured. -->
            <UiCard :title="t('cashFlow.assumptionsTitle')" :subtitle="t('cashFlow.assumptionsSubtitle')" padded>
                <StateBlock
                    v-if="assumptions.state.value !== 'ready'"
                    :state="assumptions.state.value"
                    :rows="2"
                    @retry="assumptions.load()"
                />
                <template v-else>
                    <DataTable
                        :columns="assumptionColumns"
                        :rows="assumptionRows"
                        row-key="id"
                        :empty-text="t('cashFlow.noAssumptions')"
                    >
                        <template #cell-label="{ row }">
                            <bdi>{{ row.label }}</bdi>
                            <span v-if="leftOut.get(row.id)" class="left-out">{{ isolateFigures(leftOut.get(row.id)) }}</span>
                        </template>
                        <template #cell-amount="{ row }">
                            <MoneyText :value="row.amount" :currency="row.currency" />
                        </template>
                        <template #cell-direction="{ row }">
                            {{ t(`cashFlow.direction.${row.direction}`, {}, row.direction) }}
                        </template>
                        <template #cell-status="{ row }">
                            <StatusChip :tone="row.status === 'active' ? 'positive' : 'neutral'" :label="t(`cashFlow.status.${row.status}`, {}, row.status)" />
                        </template>
                    </DataTable>
                    <p class="definition">
                        {{ locale === 'ar'
                            ? assumptions.data.value?.meta?.local_only_ar
                            : assumptions.data.value?.meta?.local_only }}
                    </p>
                </template>
            </UiCard>

            <p v-if="meta?.synced" class="synced">
                {{ t('cashFlow.synced', { at: formatDateTime(meta.synced, locale) }) }}
            </p>
        </template>
    </PageBody>
</template>

<style scoped>
.cash__truncated {
    margin: 10px 0 0;
    color: var(--text-muted);
}

.controls {
    margin-block-end: 1rem;
}

.controls__row {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.left-out { display: block; font-size: 0.8125rem; line-height: 1.6; color: var(--text-muted); }

.definition {
    margin: 0.625rem 0 0;
    font-size: 0.8125rem;
    line-height: 1.7;
    color: var(--text-muted);
}

.headline,
.supposed {
    margin-block-end: 1rem;
}

.headline__label {
    margin: 0;
    font-size: 0.8125rem;
    color: var(--text-muted);
}

.headline__value {
    margin: 0.25rem 0 0;
    font-size: 2.25rem;
    font-weight: 650;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
    color: var(--text);
}

.headline__when {
    margin: 0.375rem 0 0;
    font-size: 0.875rem;
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}

.headline__chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-block-start: 0.75rem;
}

.opening {
    margin: 0;
    font-size: 1.375rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.warning {
    margin: 0.5rem 0 0;
    font-size: 0.8125rem;
    line-height: 1.7;
    color: var(--warning-text);
}

.pairs {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
    gap: 0.75rem 1.5rem;
    margin: 0;
}

.pairs__pair dt {
    font-size: 0.8125rem;
    color: var(--text-muted);
}

.pairs__pair dd {
    margin: 0.125rem 0 0;
    font-size: 1.125rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.more > summary {
    cursor: pointer;
    font-size: 0.8125rem;
    color: var(--text-muted);
    padding-block: 0.25rem;
}

.synced {
    margin: 1rem 0 0;
    font-size: 0.75rem;
    color: var(--text-subtle);
}
</style>
