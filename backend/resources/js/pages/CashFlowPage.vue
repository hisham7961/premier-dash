<script setup>
/*
 * Cash Flow Planning — V3 §35.
 *
 * The one sentence this screen exists to keep saying: **a projected balance is not a bank
 * balance.** The opening figure is the posted ledger's view of cash, which differs from a bank
 * statement by whatever is unreconciled; everything after it is what documents already recorded
 * say will land, not what will actually land. The server states both of those in `strata` and
 * `warnings`, and they stand under the drawing itself: as much as fits in one line, the rest one press away, and
 * every sentence of it to whoever hears the page rather than sees it.
 *
 * Two controls change what the statement *means* rather than how it looks, so they sit above it
 * with their definitions beside them:
 *
 *   - **basis** — confirmed (documents only) or expected (documents plus measured payment
 *     behaviour). Expected is a forecast; confirmed is a schedule.
 *   - **scenario** — conservative, base, optimistic. Shifts the expected timing, never invents
 *     a document.
 *
 * What somebody plans is separate from both: a planned hire, a planned purchase. They are typed
 * figures, they never touch Odoo and are counted once approved, and the statement reports its minimum
 * twice — with and without them — because mixing a measured figure with a typed one and showing one
 * number is how a plan stops being evidence.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../components/AlertBanner.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import Balance from '../components/charts/Balance.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import MoneyText from '../components/MoneyText.vue';
import StatusChip from '../components/StatusChip.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import DataTable from '../components/DataTable.vue';
import LegalPayments from '../components/legal/LegalPayments.vue';
import PlannedCash from '../components/planning/PlannedCash.vue';
import ResourceState from '../components/ResourceState.vue';
import ScenarioPayments from '../components/legal/scenario/ScenarioPayments.vue';
import TaxPayments from '../components/legal/tax/TaxPayments.vue';
import UiButton from '../components/UiButton.vue';
import InBar from '../components/frame/InBar.vue';
import { cashFlow as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { isolateFigures } from '../components/figureText.js';
import { formatBucket, formatDate, formatDateTime } from '../lib/format.js';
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

const plan = computed(() => statement.data.value?.data ?? null);

const OVER_SEVERAL_DAYS = {
    minimum: { week: 'cashFlow.minimumInWeek', month: 'cashFlow.minimumInMonth' },
    shortfall: { week: 'cashFlow.shortfallInWeek', month: 'cashFlow.shortfallInMonth' },
};

/** Nothing is known to have happened on the first day of a week or a month, which can lie before today. */
const whenOf = (what, first) => {
    const grain = plan.value?.horizon?.grain;

    return t(OVER_SEVERAL_DAYS[what][grain] ?? `cashFlow.${what}On`, {
        date: grain === 'month' ? formatBucket(first, grain, locale.value, { long: true }) : formatDate(first, locale.value),
    });
};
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

/*
 * The balance of each day over what came in and went out on it: the columns of the days with the running total
 * stepped over them. Only the buckets the chain could value carry a balance — `BalanceChain` stops at the first flow
 * it cannot value — and a day with none is a gap in the line and not a nought.
 */
const balanceDays = computed(() => buckets.value.map((row) => ({
    key: row.bucket,
    name: formatDate(row.bucket, locale.value),
    balance: row.closing?.state === 'ok' ? row.closing.value : null,
    in: row.inflow?.state === 'ok' ? row.inflow.value : null,
    out: row.outflow?.state === 'ok' ? row.outflow.value : null,
})));

/*
 * Whether there is a line to draw at all.
 *
 * A reader whose role stops short of a balance, or a chain that broke at the first flow, leaves every day without one.
 * An empty field under an axis of nought to one is a scale nobody worked out, so the drawing says in words that it has
 * nothing instead, and the table below still carries every period and the engine's reason for each.
 */
const hasLine = computed(() => balanceDays.value.some((day) => day.balance !== null));

/** How much of the horizon is not on the line, where it stops, and the engine's own reason for stopping there. */
const truncation = computed(() => (dropped.value > 0 ? tn('cashFlow.bucketsWithoutClosing', dropped.value, {
    n: dropped.value,
    bucket: formatDate(firstUnavailable.value?.bucket, locale.value),
    reason: t(`metric.reason.${firstUnavailable.value?.reason}`, {}, t('metric.unavailable')),
}) : null));

/** The reading under the lowest balance, where the chain reached a day below nought: the day it first falls. */
const reading = computed(() => (plan.value?.first_shortfall ? whenOf('shortfall', plan.value.first_shortfall) : null));

const bucketColumns = computed(() => [
    { key: 'bucket', label: t('cashFlow.column.on') },
    { key: 'opening', label: t('cashFlow.column.opening'), numeric: true },
    { key: 'inflow', label: t('cashFlow.column.inflow'), numeric: true },
    { key: 'outflow', label: t('cashFlow.column.outflow'), numeric: true },
    { key: 'closing', label: t('cashFlow.column.closing'), numeric: true },
    ...(supposed.value ? [{ key: 'closing_with_assumptions', label: t('cashFlow.closingWithAssumptions'), numeric: true }] : []),
]);

onMounted(() => statement.load());
// Another question: the figures of the last one do not stand under its name while it is answered.
watch([horizon, basis, scenario, supposedId, () => filters.currency], () => {
    statement.clear();
    statement.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('cashFlow.title')" :subtitle="t('cashFlow.subtitle')" />

        <!-- The three controls that change what the statement means, each with the server's own
             definition of the setting underneath it. -->
        <!--
            The three controls that change what the statement means, in the row where whose figures and which days are
            asked everywhere else, with the server's own definition of each setting under them.
        -->
        <InBar place="scope">
            <SegmentedTabs v-model="horizon" :options="presets" :aria-label="t('cashFlow.horizonLabel')" />
            <SegmentedTabs v-model="basis" :options="bases" :aria-label="t('cashFlow.basisLabel')" />
            <SegmentedTabs v-if="scenarios.length" v-model="scenario" :options="scenarios" :aria-label="t('cashFlow.scenarioLabel')" />
        </InBar>
        <NoteLine
            v-if="meta?.basis_definition || meta?.scenario_definition"
            class="meaning"
            :notes="[bilingual(meta?.basis_definition), bilingual(meta?.scenario_definition)]"
        />

        <AlertBanner v-if="notLaidIn.length > 0" :title="t('cashFlow.supposed.cannot')">
            <p v-for="reason in notLaidIn" :key="reason" class="definition">{{ isolateFigures(reason) }}</p>
            <template #actions>
                <UiButton variant="secondary" size="sm" @click="withoutIt">{{ t('cashFlow.supposed.without') }}</UiButton>
            </template>
        </AlertBanner>
        <ResourceState v-else :resource="statement">
            <!--
                Everything below reads figures off the statement, so it is drawn only once there is one. A refused or
                failed answer is the state block's to say, and a page that reaches into a statement that never arrived
                says it with an error in the console instead.
            -->
            <template v-if="plan">
            <ScenarioPayments
                v-if="supposed"
                class="supposed"
                :supposed="supposed"
                :said="sentences('scenario')"
                :currency="meta?.currency"
                @leave="withoutIt"
            />

            <!--
                The answer to the screen's question, on the drawing that answers it: how low does cash go, when does it
                first fall below nothing, and what carries it there. The balance has a scale of its own and does not
                begin at nought; the drawing says so.
            -->
            <LeadArea
                :label="t('cashFlow.minimumLabel')"
                :reading="reading"
                :period="t('cashFlow.throughTo', { date: formatDate(plan.horizon?.to, locale) })"
                :metric="plan.minimum_cash"
                :facts="[
                    { key: 'opening', label: t('cashFlow.openingTitle'), metric: plan.opening_cash },
                    { key: 'closing', label: t('cashFlow.closing'), metric: plan.closing_cash },
                    ...(plan.has_assumptions ? [{ key: 'planned', label: t('cashFlow.minimumWithAssumptions'), metric: plan.minimum_cash_with_assumptions }] : []),
                ]"
            >
                <template #change>
                    <span v-if="plan.minimum_on" class="lead__when">{{ whenOf('minimum', plan.minimum_on) }}</span>
                    <StatusChip
                        v-if="plan.shortfall_only_with_assumptions"
                        tone="warning"
                        :label="t('cashFlow.onlyWithAssumptions')"
                    />
                    <!--
                        "It never falls below nothing" is a finding, and a finding needs a statement behind it. Where
                        the chain could not reach a lowest balance there is nothing to say it of, and the page says
                        nothing rather than reporting the absence of a shortfall it never looked for.
                    -->
                    <StatusChip
                        v-else-if="!plan.first_shortfall && plan.minimum_cash?.state === 'ok'"
                        tone="positive"
                        :label="t('cashFlow.noShortfall')"
                    />
                </template>

                <Balance
                    v-if="balanceDays.length"
                    :state="hasLine ? 'ready' : 'empty'"
                    :days="balanceDays"
                    :currency="meta?.currency"
                    :decimals="plan.minimum_cash?.decimals ?? 3"
                    :label="t('cashFlow.closing')"
                    :height="230"
                    :partly="truncation"
                    :words="hasLine ? null : truncation"
                />
                <!--
                    What the engine could not see, and what the opening figure is. As much as fits is in sight and the
                    rest is one press away; whoever hears the page hears every sentence of it.
                -->
                <NoteLine :notes="[...warnings, bilingual(meta?.strata?.actual)]" marked />

            </LeadArea>

            <!--
                The chain day by day. The table is where the engine's refusals are, so the less the drawing above can
                show the more the table is worth reading: it never goes away with the line.
            -->
            <Sheet
                v-if="buckets.length"
                :title="t('cashFlow.shortfallChartTitle')"
                :period="t('cashFlow.chartPeriod', {
                    from: formatDate(plan.horizon?.as_of, locale),
                    to: formatDate(plan.horizon?.to, locale),
                })"
            >
                <SheetPart flush>
                    <DataTable :columns="bucketColumns" :rows="buckets" row-key="bucket" :most="10">
                        <template #cell-bucket="{ row }">
                            <bdi>{{ formatDate(row.bucket, locale) }}</bdi>
                        </template>
                        <template #cell-opening="{ row }"><MoneyText :metric="row.opening" signed /></template>
                        <template #cell-inflow="{ row }"><MoneyText :metric="row.inflow" /></template>
                        <template #cell-outflow="{ row }"><MoneyText :metric="row.outflow" /></template>
                        <template #cell-closing="{ row }"><MoneyText :metric="row.closing" signed /></template>
                        <template #cell-closing_with_assumptions="{ row }"><MoneyText :metric="row.closing_with_assumptions" signed /></template>
                    </DataTable>
                </SheetPart>
            </Sheet>

            <TaxPayments v-if="taxes" :taxes="taxes" :said="sentences('taxes')" />
            <LegalPayments v-if="legalCosts" :costs="legalCosts" :said="sentences('legal')" />

            <!-- What somebody plans, kept apart from everything measured. -->
            <PlannedCash :statement="plan" @changed="statement.load()" />

            </template>

            <p v-if="plan?.worked_out_at" class="synced">
                {{ isolateFigures(t('cashFlow.workedOutAt', { when: formatDateTime(plan.worked_out_at, locale) })) }}
            </p>
            <p v-if="meta?.synced" class="synced">
                {{ t('cashFlow.synced', { at: formatDateTime(meta.synced, locale) }) }}
            </p>
        </ResourceState>
    </PageBody>
</template>

<style scoped>
.cash__truncated {
    margin: var(--space-2) 0 0;
    color: var(--text-muted);
}

.controls {
    margin-block-end: var(--space-4);
}

.controls__row {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-3);
}

.definition {
    margin: var(--space-2) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}

.headline,
.supposed {
    margin-block-end: var(--space-4);
}

.headline__label {
    margin: 0;
    font-size: var(--type-1);
    color: var(--text-muted);
}

.headline__value {
    margin: var(--space-1) 0 0;
    font-size: var(--type-5);
    font-weight: 500;
    line-height: var(--leading-tight);
    font-variant-numeric: tabular-nums;
    color: var(--text);
}

.headline__when {
    margin: var(--space-2) 0 0;
    font-size: var(--type-1);
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}

.headline__chips {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2);
    margin-block-start: var(--space-3);
}

.opening {
    margin: 0;
    font-size: var(--type-4);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}

.warning {
    margin: var(--space-2) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--warning-text);
}

.pairs {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
    gap: var(--space-3) var(--space-5);
    margin: 0;
}

.pairs__pair dt {
    font-size: var(--type-1);
    color: var(--text-muted);
}

.pairs__pair dd {
    margin: var(--space-1) 0 0;
    font-size: var(--type-3);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}

.more > summary {
    cursor: pointer;
    font-size: var(--type-1);
    color: var(--text-muted);
    padding-block: var(--space-1);
}

.synced {
    margin: var(--space-4) 0 0;
    font-size: var(--type-0);
    color: var(--text-subtle);
}

.synced + .synced {
    margin-block-start: var(--space-1);
}
</style>
