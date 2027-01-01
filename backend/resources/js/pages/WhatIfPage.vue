<script setup>
/*
 * What-if Analysis — V3 §36.
 *
 * Every figure on this screen is an estimate and every figure says so. The engine returns each
 * simulated amount with `state: 'estimated'` and a `basis` sentence naming what was supposed, and
 * this page prints that sentence rather than summarising it — the whole value of a simulator is
 * that the reader can see which part was measured and which part was assumed.
 *
 * What leads is what is left of the profit once the assumptions hold, how far that is from what was measured, and under
 * it every line of the books from where it stood to where it would stand. The levers stand beside it, so that one is
 * moved and the answer is seen without leaving either. The table under them keeps every figure of both.
 *
 * Two of the engine's refusals are deliberately visible rather than hidden:
 *
 *   - A **price change needs a volume assumption beside it.** The module will not suppose that
 *     customers buy the same amount at a different price. The form therefore adds a 0% volume
 *     row by itself when a price lever is chosen, and says that it did.
 *   - A **lever that is declared but not modelled** is listed with the reason it cannot be
 *     simulated. Leaving it out of the list would read as "there is no such lever"; greying it
 *     out without the reason reads as a broken setting.
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import StateBlock from '../components/StateBlock.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import UiButton from '../components/UiButton.vue';
import UiInput from '../components/UiInput.vue';
import FigureText from '../components/ui/FigureText.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import Tile from '../components/layout/Tile.vue';
import Range from '../components/charts/Range.vue';
import RefusalNote from '../components/legal/RefusalNote.vue';
import DataTable from '../components/DataTable.vue';
import BusinessQuestions from '../components/enterprise/whatif/BusinessQuestions.vue';
import { useAuthStore } from '../stores/auth.js';
import { whatIf as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { figure, isolate } from '../components/figureText.js';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { isAvailable } from '../lib/metric.js';
import { basesOf } from '../lib/untold.js';
import { whyMissing } from '../lib/figureNotes.js';
import { formatList } from '../lib/format.js';
import { refusalsOf } from '../lib/refusals.js';
import { useFilterStore } from '../stores/filters.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
import { inOneLine } from '../lib/bilingual.js';
import DirectionMark from '../components/ui/DirectionMark.vue';

const { t, locale } = useI18n();
const opens = useOpenable();
const filters = useFilterStore();

const filterOpen = ref(false);
const chosen = ref([]);

/** A question of the enterprise center takes the place of the one below, which is about the books. */
const business = ref(null);
const isAsking = computed(() => business.value?.isAsking ?? false);
const mayAsk = useAuthStore().can('enterprise.simulate');

const levers = useResource((signal) => api.levers(signal));
const simulation = useResource((signal, assumptions) => api.run({
    assumptions,
    ...filters.query,
    currency: filters.currency ?? undefined,
}, signal));
const running = simulation.isLoading;
const refusal = computed(() => (simulation.error.value ? refusalsOf(simulation.error.value, t, locale.value) : []));

const all = computed(() => levers.data.value?.data ?? []);
const modelled = computed(() => all.value.filter((lever) => lever.modelled));
const notModelled = computed(() => all.value.filter((lever) => !lever.modelled));
const limit = computed(() => levers.data.value?.meta?.limit_percent ?? 500);
const needsVolume = computed(() => levers.data.value?.meta?.requires_volume ?? []);

function name(lever) {
    return locale.value === 'ar' ? (lever.ar ?? lever.en) : lever.en;
}

const nameOf = (key) => name(all.value.find((lever) => lever.lever === key) ?? { en: key, ar: key });

function why(lever) {
    return locale.value === 'ar' ? (lever.reason_ar ?? lever.reason) : lever.reason;
}

/** The sentence the engine attached to a simulated figure, in the reader's language. */
/*
 * What a figure says when it refuses.
 *
 * A present figure carries a `basis` — the same sentence on every simulated line, printed once
 * below the table. A refused one carries `detail`, which is particular to that line and is the
 * only thing standing where its number would have been, so it is printed beside the line it
 * belongs to.
 */
function said(figure) {
    if (!figure || figure.state !== 'unavailable') return null;
    return locale.value === 'ar' ? (figure.detail_ar ?? figure.detail) : figure.detail;
}

const VOLUME = 'sales_volume';

/*
 * Adding a price lever adds a volume row at zero, because the engine refuses the pair otherwise
 * and a refusal the reader did not cause is worse than a default they can see and change.
 */
function add(key) {
    if (chosen.value.some((row) => row.lever === key)) return;

    chosen.value.push({ lever: key, change_percent: 0 });

    if (needsVolume.value.includes(key) && !chosen.value.some((row) => row.lever === VOLUME)) {
        chosen.value.push({ lever: VOLUME, change_percent: 0, added: true });
    }
}

/* Four steps each lever is tried with at one press; any other number is typed beside the answer. */
const STEPS = [-10, -5, 5, 10];
const stepSaid = (step) => formatPercent(String(step), { locale: locale.value, decimals: 0, signed: true });
const isUntried = computed(() => !simulated.value && !chosen.value.length && !running.value && !refusal.value.length);

function tryOut(key, step) {
    add(key);
    chosen.value.find((row) => row.lever === key).change_percent = step;
    run();
}

function drop(index) {
    chosen.value.splice(index, 1);
}

const LINES = ['revenue', 'cost_of_sales', 'gross_profit', 'gross_margin_percent', 'operating_expenses', 'unclassified_expenses', 'net_profit'];

function run() {
    if (!chosen.value.length) return;

    simulation.load(chosen.value.map((row) => ({ lever: row.lever, change_percent: Number(row.change_percent) })));
}

// What was simulated before a refusal is not what was asked for.
const simulated = computed(() => (simulation.blocked.value ? null : simulation.data.value?.data ?? null));

const rows = computed(() => {
    const data = simulated.value;
    if (!data) return [];

    // Expenses of a kind not known are a line only where the engine found any.
    return LINES.filter((key) => key !== 'unclassified_expenses' || data.baseline?.[key]).map((key) => ({
        key,
        label: t(`whatIf.line.${key}`),
        baseline: data.baseline?.[key] ?? null,
        scenario: data.scenario?.[key] ?? null,
        impact: data.impact?.[key] ?? null,
        percent: key === 'gross_margin_percent',
    })).filter((row) => row.baseline || row.scenario);
});

/** The change as a plain number, or null where the engine would not state one. */
function changeOf(row) {
    const metric = row.impact?.change;
    return metric && metric.state !== 'unavailable' ? metric.value : null;
}

function percentOf(row) {
    const metric = row.impact?.change_percent;
    return metric && metric.state !== 'unavailable' ? metric.value : null;
}

function direction(row) {
    const value = changeOf(row);
    return value === null ? 0 : Math.sign(Number(value));
}

/** The one sentence every simulated figure carries, taken from the first that carries it. */
const simulationBasis = computed(() => {
    for (const row of rows.value) {
        const sentence = locale.value === 'ar'
            ? (row.scenario?.basis_ar ?? row.scenario?.basis)
            : row.scenario?.basis;
        if (sentence) return sentence;
    }
    return null;
});

/** What some of the lines rest on beyond that: an account that was never read, a cost nobody has named. Each once, with the lines it holds for. */
const restsOn = computed(() => basesOf(rows.value.flatMap((row) => [row.baseline, row.scenario].filter(Boolean)
    .map((metric) => ({ name: row.label, metric: strip(metric) }))), { t, locale: locale.value }).map(({ why, names }) => `${formatList(names, locale.value)}: ${why}`));
function strip(metric) {
    const rest = (text) => (text && simulationBasis.value ? text.replace(simulationBasis.value, '').trim() : text);

    return { ...metric, basis: rest(metric.basis), basis_ar: rest(metric.basis_ar) };
}

/** The lines the engine would not simulate, each with its own reason. */
const refused = computed(() => rows.value.filter((row) => said(row.scenario)));

/*
 * The line that leads: the last of the books that this reader may see and the engine would simulate. Somebody the
 * profit is closed to is led by the revenue, and by nothing that says there was more.
 */
const LEADS = ['net_profit', 'gross_profit', 'revenue'];
const lead = computed(() => LEADS.map((key) => rows.value.find((row) => row.key === key)).find((row) => row && isAvailable(row.scenario)) ?? rows.value.find((row) => !row.percent) ?? null);
const signed = (metric) => figure(formatDecimal(String(metric.value), { decimals: metric.decimals ?? 3, locale: locale.value, signed: true }), metric.currency);
const moved = computed(() => {
    if (lead.value === null || changeOf(lead.value) === null) return null;
    const by = percentOf(lead.value);

    return t(by === null ? 'whatIf.movedBy' : 'whatIf.movedByShare', { change: signed(lead.value.impact.change), share: by === null ? '' : isolate(`${by}%`) });
});
const facts = computed(() => (simulated.value !== null && lead.value ? [{ key: 'baseline', label: t('whatIf.column.baseline'), metric: lead.value.baseline }] : []));
/** What it does to the cash and to the point where the costs are covered, beside the levers that did it. */
const follows = computed(() => (simulated.value === null ? [] : [
    ...(simulated.value.cash_flow_impact ? [{ key: 'cash', label: t('whatIf.cashTitle'), metric: simulated.value.cash_flow_impact.eventual_cash_change }] : []),
    ...(simulated.value.break_even ? [
        { key: 'even', label: t('whatIf.breakEvenRevenue'), metric: simulated.value.break_even.revenue },
        { key: 'distance', label: t('whatIf.breakEvenDistance'), metric: simulated.value.break_even.distance },
    ] : []),
]));
/** Why one of the three is not known stands under them, as it stood in the place of the figure. */
const followsSaid = computed(() => whyMissing(follows.value, { t, locale: locale.value }));
/** The same for the lines of the table: a line that was never measured says why, and not only that the figure is not there. */
const linesSaid = computed(() => [...new Set([
    ...refused.value.map((row) => `${row.label} \u2014 ${said(row.scenario)}`),
    ...whyMissing(rows.value.filter((row) => !row.percent && !said(row.scenario)).flatMap((row) => [row.baseline, row.scenario].filter(Boolean).map((metric) => ({ label: row.label, metric }))), { t, locale: locale.value }),
])]);
/** Whether the cash comes on a day anybody can name is part of the figure, so it stands with the sentence about it. */
const cashSaid = computed(() => {
    const cash = simulated.value?.cash_flow_impact;

    return cash ? [`${t('whatIf.cashTitle')}: ${t(cash.is_dated ? 'whatIf.dated' : 'whatIf.undated')}`, saidOf(cash, 'why')].filter(Boolean).join('. ') : null;
});
const saidOf = (block, key) => (locale.value === 'ar' ? block?.[`${key}_ar`] : block?.[key]) ?? null;
/** From where each line stood, which is known, to where it would stand, which has not happened. */
const course = computed(() => rows.value.filter((row) => !row.percent && isAvailable(row.baseline) && isAvailable(row.scenario)).map((row) => {
    const [was, would] = [row.baseline.value, row.scenario.value];

    return { key: row.key, name: row.label, low: Number(was) < Number(would) ? was : would, high: Number(was) < Number(would) ? would : was, middle: would, actual: was };
}));
const resultColumns = computed(() => [
    { key: 'label', label: t('whatIf.column.line') },
    { key: 'baseline', label: t('whatIf.column.baseline'), numeric: true },
    { key: 'scenario', label: t('whatIf.column.scenario'), numeric: true },
    { key: 'change', label: t('whatIf.column.change'), numeric: true },
]);

onMounted(() => levers.load());
watch(() => filters.analyticsQuery, () => simulated.value && run(), { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader
            :title="t('whatIf.title')"
            :subtitle="isAsking ? '' : t('whatIf.subtitle')"
            show-range
            @open-filters="filterOpen = true"
        />

        <StateBlock v-if="!isAsking && levers.state.value !== 'ready'" :state="levers.state.value" :rows="3" @retry="levers.load()" />

        <template v-else-if="!isAsking">
            <LeadArea
                :class="{ 'is-untried': !simulated && !isUntried }"
                :label="simulated && lead ? lead.label : t('whatIf.resultTitle')"
                :period="simulated ? inOneLine([t('whatIf.column.scenario'), t('whatIf.estimated')], locale) : null"
                :metric="lead?.scenario ?? null"
                :statement="simulated && lead ? null : t('whatIf.nothingTried')"
                :finding="moved"
                :facts="facts"
                :aria-busy="running"
            >
                <!-- Before anything is tried the levers themselves are the drawing: what each would do is one press away, to either side of where it stands now. -->
                <template v-if="isUntried">
                    <ul class="board hue-violet">
                        <li v-for="lever in modelled" :key="lever.lever" class="board__row">
                            <button type="button" class="board__name" @click="add(lever.lever)">{{ name(lever) }}</button>
                            <button v-for="step in STEPS" :key="step" type="button" class="board__step" :class="{ 'is-far': Math.abs(step) === 10, 'is-first-over': step === 5 }" :aria-label="`${name(lever)}, ${stepSaid(step)}`" @click="tryOut(lever.lever, step)"><bdi>{{ stepSaid(step) }}</bdi></button>
                        </li>
                    </ul>
                    <NoteLine :notes="[t('whatIf.boardHow'), t('whatIf.leversSubtitle', { limit: modelled.length }), needsVolume.length ? saidOf(levers.data.value?.meta, 'requires_volume_because') : null].filter(Boolean)" />
                    <NoteLine
                        v-if="notModelled.length"
                        :notes="[t('whatIf.notModelledTitle'), ...notModelled.map((lever) => `${name(lever)} \u2014 ${why(lever) ?? t('whatIf.notModelledUnknown')}`)]"
                        marked
                    />
                </template>
                <template v-if="simulated">
                    <Range :rows="course" from-nought :currency="lead?.scenario?.currency ?? null" :decimals="lead?.scenario?.decimals ?? 3" :label="t('whatIf.resultTitle')" :height="320" :notes="[t('whatIf.howDrawn')]" />
                    <!-- Every simulated line carries the same sentence, so it is said once. -->
                    <NoteLine :notes="[simulationBasis, ...restsOn]" />
                </template>

                <template v-if="!isUntried" #beside>
                    <Tile :title="t('whatIf.leversTitle')" :wide="12">
                        <p class="levers__how">{{ t('whatIf.leversSubtitle', { limit: modelled.length }) }}</p>
                        <div class="levers">
                            <UiButton
                                v-for="lever in modelled"
                                :key="lever.lever"
                                variant="secondary"
                                size="sm"
                                :disabled="chosen.some((row) => row.lever === lever.lever)"
                                @click="add(lever.lever)"
                            >
                                {{ name(lever) }}
                            </UiButton>
                        </div>

                        <ul v-if="chosen.length" class="chosen">
                            <li v-for="(row, index) in chosen" :key="row.lever" class="chosen__row">
                                <span class="chosen__name">
                                    {{ nameOf(row.lever) }}
                                    <small v-if="row.added">{{ t('whatIf.addedForYou') }}</small>
                                </span>
                                <span class="chosen__input">
                                    <UiInput
                                        v-model.number="row.change_percent"
                                        type="number"
                                        numeric
                                        :min="-100"
                                        :max="limit"
                                        step="0.5"
                                        :aria-label="`${nameOf(row.lever)}, ${t('whatIf.changePercent')}`"
                                        @keydown.enter.prevent="run"
                                    />
                                    <span aria-hidden="true">%</span>
                                </span>
                                <UiButton variant="ghost" size="sm" @click="drop(index)">{{ t('whatIf.remove') }}</UiButton>
                            </li>
                        </ul>

                        <RefusalNote :reasons="refusal" />
                        <div class="actions">
                            <UiButton variant="primary" :disabled="!chosen.length" :loading="running" @click="run">
                                {{ running ? t('whatIf.running') : t('whatIf.run') }}
                            </UiButton>
                        </div>
                        <!-- Why a price never moves alone, and what this installation cannot move at all, each with its reason. -->
                        <NoteLine v-if="needsVolume.length" :notes="[saidOf(levers.data.value?.meta, 'requires_volume_because')]" />
                        <NoteLine
                            v-if="notModelled.length"
                            :notes="[t('whatIf.notModelledTitle'), ...notModelled.map((lever) => `${name(lever)} \u2014 ${why(lever) ?? t('whatIf.notModelledUnknown')}`)]"
                            marked
                        />
                    </Tile>
                    <Tile v-if="follows.length" :title="t('whatIf.cashAndEven')" :wide="12">
                        <dl class="follows"><div v-for="fact in follows" :key="fact.key"><dt>{{ fact.label }}</dt><dd class="figure-column"><FigureText :metric="fact.metric" :signed="fact.key !== 'even'" /></dd></div></dl>
                        <NoteLine v-if="followsSaid.length" :notes="followsSaid" />
                        <NoteLine :notes="[cashSaid, saidOf(simulated.break_even, 'assumes')]" />
                    </Tile>
                </template>
            </LeadArea>

            <Sheet v-if="simulated" :title="t('whatIf.everyLine')" :notes="linesSaid">
                <SheetPart flush>
                    <DataTable :columns="resultColumns" :rows="rows" row-key="key">
                        <template #cell-baseline="{ row }">
                            <bdi v-if="row.percent">{{ row.baseline?.value ?? '—' }}%</bdi>
                            <FigureText v-else :metric="row.baseline" />
                        </template>
                        <template #cell-scenario="{ row }">
                            <bdi v-if="row.percent">{{ row.scenario?.value ?? '—' }}%</bdi>
                            <FigureText v-else :metric="row.scenario" />
                        </template>
                        <!--
                            `change` and `change_percent` are metric envelopes and not numbers: a figure the engine refused
                            carries a reason in place of a value. A cost that rises and a profit that rises are not the same
                            news, so the direction is marked and never coloured.
                        -->
                        <template #cell-change="{ row }">
                            <template v-if="changeOf(row) !== null">
                                <DirectionMark v-if="direction(row) !== 0" :direction="direction(row) > 0 ? 'up' : 'down'" />
                                <!-- A margin moves in points, not per cent. -->
                                <span v-if="row.percent">{{ t('whatIf.points', { n: changeOf(row) }) }}</span>
                                <bdi v-else>{{ signed(row.impact.change) }}</bdi>
                                <small v-if="percentOf(row) !== null" class="share"><bdi>{{ percentOf(row) }}%</bdi></small>
                            </template>
                            <span v-else>—</span>
                        </template>
                    </DataTable>
                </SheetPart>
            </Sheet>
        </template>

        <BusinessQuestions v-if="mayAsk" ref="business" />
        <p v-if="opens({ name: 'legal.simulator' })" class="elsewhere">
            {{ t('whatIf.withTheLaw') }}
            <router-link :to="{ name: 'legal.simulator' }">{{ t('legal.modules.simulator') }}</router-link>
        </p>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
/* Before anything is tried there is one line to say, and it takes the height of a line. */
.is-untried :deep(.area__lead) { align-self: start; }
/* A lever a row, less to one side of where it stands and more to the other; the further step is the longer one. */
.board { display: grid; gap: var(--space-2); margin: var(--space-4) 0; padding: 0; list-style: none; }
.board__row { display: grid; gap: var(--space-1); grid-template-columns: repeat(6, minmax(0, 1fr)); }
.board__name { grid-column: 1 / -1; min-block-size: var(--frame-touch); padding: 0; border: 0; background: none; color: var(--text); font: inherit; font-weight: var(--weight-name); text-align: start; text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; cursor: pointer; }
.board__step { min-block-size: var(--frame-touch); border: 0; border-radius: var(--corner-pill); background: none; box-shadow: inset 0 0 0 1px var(--hue); color: var(--text); font: inherit; font-size: var(--type-2); font-weight: var(--weight-figure); cursor: pointer; }
.board__step.is-far { grid-column: span 2; background: var(--hue-deep); color: var(--on); }
.board__step.is-first-over { margin-inline-start: var(--space-2); }
.board__step:hover, .board__step.is-far:hover { background: var(--signal); color: var(--on-signal); }
.board__name:focus-visible, .board__step:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
@media (min-width: 900px) { .board__row { grid-template-columns: minmax(0, 2fr) repeat(6, minmax(0, 1fr)); align-items: center; } .board__name { grid-column: auto; } }
.levers { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.levers__how { margin: 0; color: var(--text-3); font-size: var(--type-1); }
.chosen { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.chosen__row { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: var(--space-2); }
.chosen__name { min-inline-size: 0; font-size: var(--type-1); font-weight: 500; }
.chosen__name small { display: block; color: var(--text-3); font-size: var(--type-0); font-weight: 400; }
.chosen__input { display: flex; align-items: center; gap: var(--space-1); inline-size: 6.5rem; }
.actions { margin-block: var(--space-4) var(--space-3); }
.follows { margin: 0 0 var(--space-3); font-size: var(--type-1); }
.follows > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-4); padding-block: var(--space-2); }
.follows dt { color: var(--text-2); }
.follows dd { margin: 0; font-weight: 500; }
.share { display: block; color: var(--text-3); font-size: var(--type-0); }
.elsewhere { margin: 0; color: var(--text-2); font-size: var(--type-1); }
</style>
