<script setup>
/*
 * What-if Analysis — V3 §36.
 *
 * Every figure on this screen is an estimate and every figure says so. The engine returns each
 * simulated amount with `state: 'estimated'` and a `basis` sentence naming what was supposed, and
 * this page prints that sentence rather than summarising it — the whole value of a simulator is
 * that the reader can see which part was measured and which part was assumed.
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
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import UiButton from '../components/UiButton.vue';
import UiCard from '../components/UiCard.vue';
import BusinessQuestions from '../components/enterprise/whatif/BusinessQuestions.vue';
import { useAuthStore } from '../stores/auth.js';
import { whatIf as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { refusalsOf } from '../lib/refusals.js';
import { useFilterStore } from '../stores/filters.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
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
const refusal = computed(() => (simulation.error.value ? refusalsOf(simulation.error.value, t, locale.value).join(' ') : null));

const all = computed(() => levers.data.value?.data ?? []);
const modelled = computed(() => all.value.filter((lever) => lever.modelled));
const notModelled = computed(() => all.value.filter((lever) => !lever.modelled));
const limit = computed(() => levers.data.value?.meta?.limit_percent ?? 500);
const needsVolume = computed(() => levers.data.value?.meta?.requires_volume ?? []);

function name(lever) {
    return locale.value === 'ar' ? (lever.ar ?? lever.en) : lever.en;
}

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

/** The lines the engine would not simulate, each with its own reason. */
const refused = computed(() => rows.value.filter((row) => said(row.scenario)));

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

        <BusinessQuestions v-if="mayAsk" ref="business" />

        <StateBlock v-if="!isAsking && levers.state.value !== 'ready'" :state="levers.state.value" :rows="3" @retry="levers.load()" />

        <template v-else-if="!isAsking">
            <UiCard :title="t('whatIf.leversTitle')" :subtitle="t('whatIf.leversSubtitle', { limit: modelled.length })" padded>
                <div class="levers">
                    <UiButton
                        v-for="lever in modelled"
                        :key="lever.lever"
                        variant="ghost"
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
                            {{ name(all.find((lever) => lever.lever === row.lever) ?? { en: row.lever, ar: row.lever }) }}
                            <StatusChip v-if="row.added" tone="info" :label="t('whatIf.addedForYou')" />
                        </span>
                        <span class="chosen__input">
                            <input
                                v-model.number="row.change_percent"
                                type="number"
                                :min="-100"
                                :max="limit"
                                step="0.5"
                                class="chosen__field"
                                :aria-label="t('whatIf.changePercent')"
                            >
                            <span aria-hidden="true">%</span>
                        </span>
                        <UiButton variant="ghost" size="sm" @click="drop(index)">{{ t('whatIf.remove') }}</UiButton>
                    </li>
                </ul>

                <p v-if="needsVolume.length" class="definition">
                    {{ locale === 'ar'
                        ? levers.data.value?.meta?.requires_volume_because_ar
                        : levers.data.value?.meta?.requires_volume_because }}
                </p>

                <div class="actions">
                    <UiButton :disabled="!chosen.length || running" @click="run">
                        {{ running ? t('whatIf.running') : t('whatIf.run') }}
                    </UiButton>
                </div>
            </UiCard>

            <!--
                Levers the brief names and this installation cannot simulate, each with its reason. Leaving them out
                would read as "there is no such lever"; eight paragraphs of them above the answer is a wall a reader
                learns to scroll past. So: the title, one line of them, and all of them to whoever asks or listens.
            -->
            <NoteLine
                v-if="notModelled.length"
                :notes="[t('whatIf.notModelledTitle'), ...notModelled.map((lever) => `${name(lever)} \u2014 ${why(lever) ?? t('whatIf.notModelledUnknown')}`)]"
                marked
            />

            <UiCard v-if="refusal" padded>
                <p class="refusal">{{ refusal }}</p>
            </UiCard>

            <template v-if="simulated">
                <!--
                    One answer, in three parts: what every line becomes, what it does to cash, and where it breaks
                    even. They were three cards; a reader comparing them was scrolling between them.
                -->
                <Sheet :title="t('whatIf.resultTitle')">
                    <template #acts><StatusChip tone="warning" :label="t('whatIf.estimated')" /></template>

                    <SheetPart flush>
                    <table class="result">
                        <thead>
                            <tr>
                                <th scope="col">{{ t('whatIf.column.line') }}</th>
                                <th scope="col">{{ t('whatIf.column.baseline') }}</th>
                                <th scope="col">{{ t('whatIf.column.scenario') }}</th>
                                <th scope="col">{{ t('whatIf.column.change') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in rows" :key="row.key">
                                <th scope="row">{{ row.label }}</th>
                                <td>
                                    <span v-if="row.percent" dir="ltr">{{ row.baseline?.value ?? '—' }}%</span>
                                    <MoneyText v-else :metric="row.baseline" />
                                </td>
                                <td>
                                    <span v-if="row.percent" dir="ltr">{{ row.scenario?.value ?? '—' }}%</span>
                                    <MoneyText v-else :metric="row.scenario" />
                                </td>
                                <!-- `change` and `change_percent` are metric envelopes, not
                                     numbers: a figure the engine refused carries a reason in
                                     place of a value, and reading `.value` off them is what
                                     keeps a refusal from being printed as an object. -->
                                <td dir="ltr" :class="{ up: direction(row) > 0, down: direction(row) < 0 }">
                                    <template v-if="changeOf(row) !== null">
                                        <!--
                                            A mark only where there is a direction to mark. The mark for "neither way"
                                            is a dash, and a dash on the left of a figure in a column of money is read
                                            as a minus sign, which is the one thing it does not mean.
                                        -->
                                        <DirectionMark v-if="direction(row) !== 0" :direction="direction(row) > 0 ? 'up' : 'down'" />
                                        <MoneyText v-if="!row.percent" :metric="row.impact.change" signed />
                                        <!-- A margin moves in percentage points, not per cent:
                                             a bare 0.33 under a column of money reads as money,
                                             and "0.33%" would be a different claim again. -->
                                        <span v-else>{{ t('whatIf.points', { n: changeOf(row) }) }}</span>
                                        <span v-if="percentOf(row) !== null" class="change__percent">
                                            {{ percentOf(row) }}%
                                        </span>
                                    </template>
                                    <span v-else>—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Every simulated line carries the same sentence, so it is printed once
                         rather than six times under one table. -->
                    <NoteLine :notes="[simulationBasis, ...refused.map((row) => `${row.label} \u2014 ${said(row.scenario)}`)]" marked />
                    </SheetPart>

                    <SheetPart v-if="simulated.cash_flow_impact" :title="t('whatIf.cashTitle')">
                        <p class="opening figure-column"><MoneyText :metric="simulated.cash_flow_impact.eventual_cash_change" signed /></p>
                        <StatusChip
                            :tone="simulated.cash_flow_impact.is_dated ? 'info' : 'warning'"
                            :label="simulated.cash_flow_impact.is_dated ? t('whatIf.dated') : t('whatIf.undated')"
                        />
                        <NoteLine :notes="[locale === 'ar' ? simulated.cash_flow_impact.why_ar : simulated.cash_flow_impact.why]" />
                    </SheetPart>

                    <SheetPart v-if="simulated.break_even" :title="t('whatIf.breakEvenTitle')">
                        <dl class="pairs">
                            <div class="pairs__pair">
                                <dt>{{ t('whatIf.breakEvenRevenue') }}</dt>
                                <dd class="figure-column"><MoneyText :metric="simulated.break_even.revenue" /></dd>
                            </div>
                            <div class="pairs__pair">
                                <dt>{{ t('whatIf.breakEvenDistance') }}</dt>
                                <dd class="figure-column"><MoneyText :metric="simulated.break_even.distance" signed /></dd>
                            </div>
                        </dl>
                        <NoteLine :notes="[locale === 'ar' ? simulated.break_even.assumes_ar : simulated.break_even.assumes]" />
                    </SheetPart>
                </Sheet>
            </template>
        </template>

        <p v-if="opens({ name: 'legal.simulator' })" class="definition elsewhere">
            {{ t('whatIf.withTheLaw') }}
            <router-link :to="{ name: 'legal.simulator' }">{{ t('legal.modules.simulator') }}</router-link>
        </p>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
/* A lever is pressable, so it looks pressable: a ghost button in a row of ghost buttons reads
   as a line of prose until someone hovers it. */
.change__percent {
    color: var(--text-muted);
    font-size: var(--type-1);
    margin-inline-start: var(--space-1);
}

.levers > :deep(button) {
    border: 1px solid var(--border);
    border-radius: var(--corner-pill);
}

.levers > :deep(button:disabled) {
    background: var(--brand-100);
    border-color: transparent;
    color: var(--brand-800);
}

.levers {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2);
}

.chosen {
    list-style: none;
    margin: var(--space-4) 0 0;
    padding: 0;
    display: grid;
    gap: var(--space-2);
}

/* Held apart by the room round it, not by a rule: a list in a panel is not ruled paper (SYSTEM.md, 28 December). */
.chosen__row {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    flex-wrap: wrap;
    padding-block: var(--space-3);
}

.chosen__name {
    flex: 1 1 10rem;
    display: flex;
    align-items: center;
    gap: var(--space-2);
    font-weight: 500;
}

.chosen__input {
    display: flex;
    align-items: center;
    gap: var(--space-1);
    color: var(--text-muted);
}

.chosen__field {
    inline-size: 5.5rem;
    padding: var(--space-1) var(--space-2);
    border-radius: var(--radius-sm);
    background: var(--surface);
    color: var(--text);
    font-variant-numeric: tabular-nums;
    text-align: end;
}

.actions {
    margin-block-start: var(--space-4);
}

.definition {
    margin: var(--space-2) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}

.elsewhere a {
    font-weight: 500;
    color: var(--brand-ink);
    text-decoration-line: underline;
}

.definition:empty {
    display: none;
}

.refusal {
    margin: 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--danger-text);
}

/* A lever's name and its reason are two things. The separator is CSS, not markup, so a screen
   reader does not read an em dash as part of the lever's name. */
.plain li strong::after {
    content: ' — ';
    font-weight: 400;
    color: var(--text-subtle);
}

.plain {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: var(--space-2);
}

.result {
    width: 100%;
    border-collapse: collapse;
    margin-block-start: var(--space-3);
    font-variant-numeric: tabular-nums;
}

.result th,
.result td {
    padding: var(--space-2) 0;
    text-align: var(--side-of-figures);
}

.result thead th {
    border-block-end: 1px solid var(--border);
    color: var(--text-muted);
    font-weight: 500;
    font-size: var(--type-1);
}

.result tbody th {
    text-align: start;
    font-weight: 500;
    color: var(--text-muted);
}

.up {
    color: var(--positive-text);
}

.down {
    color: var(--danger-text);
}

.opening {
    margin: 0 0 var(--space-2);
    font-size: var(--type-4);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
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
</style>
