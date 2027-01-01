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
import FigureText from '../components/ui/FigureText.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import Balance from '../components/charts/Balance.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import MoreRows from '../components/MoreRows.vue';
import RowLine from '../components/layout/RowLine.vue';
import StatusChip from '../components/StatusChip.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import DataTable from '../components/DataTable.vue';
import LegalPayments from '../components/legal/LegalPayments.vue';
import PlannedCash from '../components/planning/PlannedCash.vue';
import ResourceState from '../components/ResourceState.vue';
import Share from '../components/records/Share.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import ScenarioPayments from '../components/legal/scenario/ScenarioPayments.vue';
import TaxPayments from '../components/legal/tax/TaxPayments.vue';
import UiButton from '../components/UiButton.vue';
import InBar from '../components/frame/InBar.vue';
import PageComing from '../components/layout/PageComing.vue';
import { cashFlow as api } from '../api/endpoints.js';
import { useFirstFew } from '../composables/useFirstFew.js';
import Untold from '../components/ui/Untold.vue';
import { untoldOf } from '../lib/untold.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { isolateFigures } from '../components/figureText.js';
import { formatBucket, formatDate, formatDateTime } from '../lib/format.js';
import { decimalSign } from '../lib/money.js';
import { inView } from '../lib/share.js';
import { isAvailable, unavailableText } from '../lib/metric.js';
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

/** Nothing is known to have happened on the first day of a week or a month, which can lie before today. */
const lowestOn = (first) => {
    const grain = plan.value?.horizon?.grain;

    return t({ week: 'cashFlow.minimumInWeek', month: 'cashFlow.minimumInMonth' }[grain] ?? 'cashFlow.minimumOn', {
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

const scenarios = computed(() => (meta.value?.scenarios ?? ['optimistic', 'base', 'conservative']).map((key) => ({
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
/** What the first day began with stands before it, so that the fall to what is due is on the drawing. */
const balanceDays = computed(() => [...(isAvailable(plan.value?.opening_cash) ? [{ key: 'opening', name: t('cashFlow.openingTitle'), balance: plan.value.opening_cash.value }] : []), ...buckets.value.map((row) => ({
    key: row.bucket,
    name: formatDate(row.bucket, locale.value),
    balance: row.closing?.state === 'ok' ? row.closing.value : null,
    in: row.inflow?.state === 'ok' ? row.inflow.value : null,
    out: row.outflow?.state === 'ok' ? row.outflow.value : null,
}))]);

/*
 * Whether there is a line to draw at all.
 *
 * A reader whose role stops short of a balance, or a chain that broke at the first flow, leaves every day without one.
 * An empty field under an axis of nought to one is a scale nobody worked out, so the drawing says in words that it has
 * nothing instead, and the table below still carries every period and the engine's reason for each.
 */
const hasLine = computed(() => buckets.value.some((row) => row.closing?.state === 'ok'));

/** How much of the horizon is not on the line, where it stops, and the engine's own reason for stopping there. */
const truncation = computed(() => (dropped.value > 0 ? tn('cashFlow.bucketsWithoutClosing', dropped.value, {
    n: dropped.value,
    bucket: formatDate(firstUnavailable.value?.bucket, locale.value),
    reason: t(`metric.reason.${firstUnavailable.value?.reason}`, {}, t('metric.unavailable')),
}) : null));

/**
 * The day cash goes under nothing leads wherever the chain reached one, and the lowest balance stands under it; otherwise that balance leads. "It never falls below nothing" is a finding and needs a statement behind it: where the chain could not reach a lowest
 * balance the page says nothing of it.
 */
const under = computed(() => plan.value?.first_shortfall ?? null);
const underName = computed(() => t({ week: 'cashFlow.goesUnder.week', month: 'cashFlow.goesUnder.month' }[plan.value?.horizon?.grain] ?? 'cashFlow.goesUnder.day'));
const dayOf = (first) => (plan.value?.horizon?.grain === 'month' ? formatBucket(first, 'month', locale.value, { long: true }) : formatDate(first, locale.value));
/** Where the horizon ends at its lowest the two are one figure, said once under both names. */
const same = (one, other) => isAvailable(one) && isAvailable(other) && one.value === other.value;
const endsLowest = computed(() => same(plan.value?.closing_cash, plan.value?.minimum_cash));
const endsLowestPlanned = computed(() => same(plan.value?.closing_cash_with_assumptions, plan.value?.minimum_cash_with_assumptions));
const lowName = computed(() => t(endsLowest.value ? 'cashFlow.minimumAndClosing' : 'cashFlow.minimumLabel'));
const whyNot = (metric) => unavailableText(metric, t, locale.value);
/** Where the lowest balance is not known every balance after the first is not either: the reason leads, and no row of words repeats it. One missing for another reason says its own. */
const facts = computed(() => [
    { key: 'opening', label: t('cashFlow.openingTitle'), metric: plan.value.opening_cash },
    ...(endsLowest.value ? [] : [{ key: 'closing', label: t('cashFlow.closing'), metric: plan.value.closing_cash }]),
    ...(plan.value.has_assumptions && !endsLowestPlanned.value ? [{ key: 'closing_planned', label: t('cashFlow.closingWithAssumptions'), metric: plan.value.closing_cash_with_assumptions }] : []),
    ...(plan.value.has_assumptions ? [{ key: 'planned', label: t(endsLowestPlanned.value ? 'cashFlow.minimumAndClosingPlanned' : 'cashFlow.minimumWithAssumptions'), metric: plan.value.minimum_cash_with_assumptions }] : []),
].filter(({ metric }) => isAvailable(metric) || isAvailable(plan.value.minimum_cash) || whyNot(metric) !== whyNot(plan.value.minimum_cash)));

/** The period in which most goes out: one of the rows below, picked out and not worked out. */
const heaviest = computed(() => {
    const known = buckets.value.filter(({ outflow }) => isAvailable(outflow) && decimalSign(outflow.value) !== 0);

    return known.length === 0 ? null : known.reduce((one, other) => (Number(other.outflow.value) > Number(one.outflow.value) ? other : one));
});

/* ── The periods one by one ── */
/** What a scenario supposes moves its own balance alone, in periods that are still without it. */
const isSupposedStill = ({ opening_with_assumptions: from, closing_with_assumptions: to }) => isAvailable(from) && isAvailable(to) && from.value === to.value;
/** A period in which nothing moves says what the one before it said. One with a figure that is missing is never left out. */
const isStill = (row) => [row.inflow, row.outflow].every((flow) => isAvailable(flow) && decimalSign(flow.value) === 0) && isAvailable(row.closing) && (!supposed.value || isSupposedStill(row));
const every = ref(false);
const still = computed(() => buckets.value.filter(isStill).length);
const listed = computed(() => (every.value ? buckets.value : buckets.value.filter((row) => !isStill(row))));
/** How many plans are held: with none, their tile is a line over the width. */
const planned = ref(null);
const which = computed(() => [{ value: false, label: t('cashFlow.moving') }, { value: true, label: t('cashFlow.everyPeriod') }]);
const flowOf = (key) => (row) => (isAvailable(row[key]) ? row[key].value : null);
/** What came in and what goes out are on one scale, so that the two columns can be set against each other. */
const flowShare = computed(() => {
    const both = buckets.value.flatMap((row) => [{ value: flowOf('inflow')(row) }, { value: flowOf('outflow')(row) }]);
    const share = inView(both, ({ value }) => value);

    return (row, key) => share({ value: flowOf(key)(row) });
});
const isNothing = (metric) => isAvailable(metric) && decimalSign(metric.value) === 0;
/** On a phone a period is a line: its day and what it closes at, and under them what came and went. */
const isNarrow = useNarrow('row');
/** Where the row for whose figures these are would run on past its edge, what the day was counted on has a row of its own. */
const isInHand = useNarrow();
const few = useFirstFew(listed, 8);
const allColumns = computed(() => [
    { key: 'bucket', label: t('cashFlow.column.on'), primary: true },
    { key: 'inflow', label: t('cashFlow.column.inflow'), numeric: true },
    { key: 'outflow', label: t('cashFlow.column.outflow'), numeric: true },
    { key: 'closing', label: t('cashFlow.column.closing'), numeric: true, figure: true },
    ...(supposed.value ? [{ key: 'closing_with_assumptions', label: t('cashFlow.closingWithAssumptions'), numeric: true }] : []),
]);
/** What is told of no period at all is no column: its reason stands once over the table. What is told of some stays as it is. */
const untold = computed(() => allColumns.value.filter(({ key, primary }) => !primary && buckets.value.every((row) => !isAvailable(row[key]))));
const unseen = computed(() => untoldOf(untold.value.map(({ key, label }) => ({ name: label, metric: buckets.value.find((row) => row[key])?.[key] })), { t, locale: locale.value, least: 1 }).untold);
const bucketColumns = computed(() => allColumns.value.filter((one) => !untold.value.includes(one)));
const isTold = (key) => bucketColumns.value.some((one) => one.key === key);

onMounted(() => statement.load());
// Another question: the figures of the last one do not stand under its name while it is answered.
watch([horizon, basis, scenario, supposedId, () => filters.currency], () => {
    statement.clear();
    statement.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('cashFlow.title')" :purpose="t('cashFlow.subtitle')" />

        <!--
            The three controls that change what the statement means, in the row where whose figures and which days are
            asked everywhere else. The server's own definition of each setting stands under the drawing it changes.
        -->
        <!-- In a hand the bar has room for the companies alone; how far and on what the day that leads was counted stands over it, in sight. -->
        <component :is="isInHand ? 'div' : InBar" v-bind="isInHand ? { class: 'counted' } : { place: 'scope' }">
            <SegmentedTabs v-model="horizon" :options="presets" :aria-label="t('cashFlow.horizonLabel')" />
            <SegmentedTabs v-model="basis" :options="bases" :aria-label="t('cashFlow.basisLabel')" />
            <SegmentedTabs v-if="scenarios.length" v-model="scenario" :options="scenarios" :aria-label="t('cashFlow.scenarioLabel')" />
        </component>

        <AlertBanner v-if="notLaidIn.length > 0" :title="t('cashFlow.supposed.cannot')">
            <p v-for="reason in notLaidIn" :key="reason" class="definition">{{ isolateFigures(reason) }}</p>
            <template #actions>
                <UiButton variant="secondary" size="sm" @click="withoutIt">{{ t('cashFlow.supposed.without') }}</UiButton>
            </template>
        </AlertBanner>
        <ResourceState v-else :resource="statement">
            <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="bay" :reach="104" @retry="again" /></template>
            <!--
                Everything below reads figures off the statement, so it is drawn only once there is one. A refused or
                failed answer is the state block's to say, and a page that reaches into a statement that never arrived
                says it with an error in the console instead.
            -->
            <template v-if="plan">
            <ScenarioPayments
                v-if="supposed"
                :supposed="supposed"
                :said="sentences('scenario')"
                :currency="meta?.currency"
                @leave="withoutIt"
            />

            <!--
                The answer to the screen's question on the drawing that answers it: the day cash goes under nothing, with how low it gets
                after it. Where no such day was reached, how low it gets leads itself. Beside its foot stands the period in which most goes out. The balance has a scale of its own and does
                not begin at nought; the drawing says so.
            -->
            <LeadArea
                :form="heaviest ? 'bay' : null" across :reach="104" :rows="[500, 60]"
                class="course" :class="{ 'course--day': under }" :label="under ? underName : lowName"
                :period="t('cashFlow.throughTo', { date: formatDate(plan.horizon?.to, locale) })"
                :metric="plan.minimum_cash"
                :statement="under ? dayOf(under) : null"
                :facts="facts"
            >
                <template #change>
                    <p v-if="under" class="low"><span>{{ lowName }}</span><b class="big"><FigureText :metric="plan.minimum_cash" reason /></b></p>
                    <span v-if="plan.minimum_on && plan.minimum_on !== under">{{ lowestOn(plan.minimum_on) }}</span>
                    <StatusChip v-if="plan.shortfall_only_with_assumptions" tone="warning" :label="t('cashFlow.onlyWithAssumptions')" />
                    <StatusChip v-else-if="!under && plan.minimum_cash?.state === 'ok'" tone="positive" :label="t('cashFlow.noShortfall')" />
                </template>

                <Balance
                    v-if="balanceDays.length"
                    :state="hasLine ? 'ready' : 'empty'"
                    :days="balanceDays"
                    :currency="meta?.currency"
                    :decimals="plan.minimum_cash?.decimals ?? 3"
                    :label="t('cashFlow.closing')"
                    :height="280"
                    :partly="truncation"
                    :words="hasLine ? null : truncation"
                />
                <!--
                    What the engine could not see, what the opening figure is, and what the basis and the case that were chosen mean. As much as fits is in sight and the rest is one press
                    away; whoever hears the page hears every sentence of it.
                -->
                <template #foot><NoteLine :notes="[...warnings, bilingual(meta?.strata?.actual), bilingual(meta?.basis_definition), bilingual(meta?.scenario_definition)]" marked /></template>
                <template v-if="heaviest" #beside="{ grips }">
                    <Tile hue="coral" class="most" :wide="4" :title="t('cashFlow.heaviest')" :period="dayOf(heaviest.bucket)" :grips="grips">
                        <p class="most__sum big"><FigureText :metric="heaviest.outflow" /></p>
                        <template #foot><p class="most__in">{{ t('cashFlow.cameIn') }} <FigureText :metric="heaviest.inflow" /></p></template>
                    </Tile>
                </template>
            </LeadArea>

            <TileGrid>
                <PlannedCash :statement="plan" :wide="(taxes || legalCosts) && planned !== 0 ? 5 : 12" @held="planned = $event" @changed="statement.load()" />
                <TaxPayments v-if="taxes" :taxes="taxes" :said="sentences('taxes')" :wide="planned === 0 ? 12 : 7" />
                <LegalPayments v-if="legalCosts" :costs="legalCosts" :said="sentences('legal')" :wide="taxes || planned === 0 ? 12 : 7" />
            </TileGrid>

            <!--
                The chain period by period. The table is where the engine's refusals are, so the less the drawing above can show the more
                the table is worth reading: it never goes away with the line.
            -->
            <Sheet
                v-if="buckets.length"
                :title="t('cashFlow.shortfallChartTitle')"
                :period="t('cashFlow.chartPeriod', {
                    from: formatDate(plan.horizon?.as_of, locale),
                    to: formatDate(plan.horizon?.to, locale),
                })"
            >
                <template v-if="still > 0" #acts><SegmentedTabs v-model="every" :options="which" :aria-label="t('cashFlow.whichPeriods')" /></template>
                <SheetPart v-if="unseen.length > 0"><Untold :groups="unseen" /></SheetPart>
                <SheetPart v-if="bucketColumns.length > 1" flush>
                    <ul v-if="isNarrow" class="periods" :aria-label="t('cashFlow.closing')">
                        <li v-for="row in few.shown.value" :key="row.bucket">
                            <RowLine :name="formatDate(row.bucket, locale)" :figure-label="isTold('closing') ? t('cashFlow.closing') : null">
                                <FigureText v-if="isTold('closing')" :metric="row.closing" :tone="isAvailable(row.closing) && decimalSign(row.closing.value) < 0 ? 'danger' : null" />
                                <template #under>
                                    <span v-for="key in ['inflow', 'outflow'].filter((one) => isTold(one) && !isNothing(row[one]))" :key="key">{{ t(`cashFlow.column.${key}`) }} <FigureText :metric="row[key]" :show-currency="false" /></span>
                                    <span v-if="isTold('closing_with_assumptions')">{{ t('cashFlow.closingWithAssumptions') }} <FigureText :metric="row.closing_with_assumptions" :show-currency="false" /></span>
                                </template>
                            </RowLine>
                        </li>
                    </ul>
                    <MoreRows v-if="isNarrow && few.isLong.value" inset :all="few.all.value" :count="listed.length" @toggle="few.toggle" />
                    <DataTable v-if="!isNarrow" :columns="bucketColumns" :rows="listed" row-key="bucket" :most="10" :empty-text="t('cashFlow.nothingMoves')">
                        <template #cell-bucket="{ row }"><bdi>{{ formatDate(row.bucket, locale) }}</bdi></template>
                        <template v-for="(hue, key) in { inflow: 'azure', outflow: 'coral' }" :key="key" #[`cell-${key}`]="{ row }">
                            <span v-if="isNothing(row[key])" class="nothing">–<span class="sr-only">0</span></span>
                            <Share v-else :of="flowShare(row, key)" :hue="hue" is-open><FigureText :metric="row[key]" :show-currency="false" /></Share>
                        </template>
                        <template #cell-closing="{ row }"><FigureText :metric="row.closing" :tone="isAvailable(row.closing) && decimalSign(row.closing.value) < 0 ? 'danger' : null" /></template>
                        <template #cell-closing_with_assumptions="{ row }"><FigureText :metric="row.closing_with_assumptions" /></template>
                    </DataTable>
                </SheetPart>
            </Sheet>

            </template>

            <p v-if="plan?.worked_out_at || meta?.synced" class="synced">
                <span v-if="plan?.worked_out_at">{{ isolateFigures(t('cashFlow.workedOutAt', { when: formatDateTime(plan.worked_out_at, locale) })) }}</span>
                <span v-if="meta?.synced">{{ t('cashFlow.synced', { at: formatDateTime(meta.synced, locale) }) }}</span>
            </p>
        </ResourceState>
    </PageBody>
</template>

<style scoped>
/* A day that leads is as large as a figure that does. */
.course--day :deep(.area__figure--words) { max-width: none; font-size: clamp(var(--type-5), 5vw, var(--type-7)); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.low { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; font-size: var(--type-2); color: var(--text-2); }
.low b { font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-tight); color: var(--critical); }
/* Held in a hand the figures around it stand two and two, so that the drawing is not far. */
@media (max-width: 640px) {
    .course :deep(.area__facts) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); }
    .course :deep(.area__facts dd) { font-size: var(--type-3); }
}
.counted { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.counted :deep(.seg__item) { padding-inline: var(--space-2); }
.definition { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.most__sum { margin: auto 0 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.most__in { margin: 0; font-size: var(--type-1); }
.periods { margin: 0; padding: 0 var(--table-inset); list-style: none; }
.periods li { padding-block: var(--space-3); }
.nothing { color: var(--text-3); }
.synced { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; padding-inline: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
</style>
