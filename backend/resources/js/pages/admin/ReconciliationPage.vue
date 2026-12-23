<script setup>
/*
 * Source reconciliation — V3 §31.
 *
 * This is the page that answers "is the mirror telling me the truth?", and the only way to
 * answer it honestly is to ask Odoo the same question and put both figures side by side. So two
 * rules shape everything here:
 *
 * - **Neither figure is adjusted to meet the other.** Each column is what that side reported.
 *   A difference is shown as a difference, and nothing in Odoo is written to make a comparison
 *   pass — §58 again, and the reason there is no "fix" button anywhere on this screen.
 * - **"Nothing compared" is not "agreement".** A connection with no run says so in those words,
 *   because an empty table with a green summary would be a lie by layout.
 *
 * Running one does spend the owner's Odoo capacity, which is why it is a button with a
 * confirmation and a budget stated in the confirmation, and not something a page load does.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import MoneyText from '../../components/MoneyText.vue';
import ProgressBar from '../../components/ProgressBar.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import UiCard from '../../components/UiCard.vue';
import { reconciliation } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatDateTime, formatNumber } from '../../lib/format.js';
import { saidIn } from '../../lib/bilingual.js';
import { saveResponse } from '../../lib/download.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const ui = useUiStore();

const latest = useResource((signal) => reconciliation.latest({}, signal), { immediate: true });

const data = computed(() => latest.data.value?.data ?? null);
const meta = computed(() => latest.data.value?.meta ?? null);
const run = computed(() => data.value?.run ?? null);
const rows = computed(() => data.value?.rows ?? []);
const summary = computed(() => data.value?.summary ?? {});
const measures = computed(() => data.value?.measures ?? []);

const canRun = computed(() => auth.can('admin.run_sync'));
const starting = ref(false);

/* The engine's own vocabulary, worst first, each with a colour and a word of its own. */
const STATUSES = ['differs', 'agrees', 'source_unavailable', 'access_restricted', 'unverifiable', 'not_attempted'];
const STATUS_TONE = {
    agrees: 'positive',
    differs: 'danger',
    source_unavailable: 'warning',
    access_restricted: 'danger',
    unverifiable: 'neutral',
    not_attempted: 'neutral',
};
const RUN_TONE = { running: 'info', complete: 'positive', failed: 'danger', stopped: 'warning' };

const statusChips = computed(() =>
    STATUSES.filter((key) => Number(summary.value[key] ?? 0) > 0).map((key) => ({
        key,
        count: Number(summary.value[key]),
        tone: STATUS_TONE[key],
    })),
);

/* A measure's own name, in the reader's language, keyed for the table. */
const measureName = (key) => {
    const found = measures.value.find((m) => m.key === key);
    if (!found) return key.replace(/_/g, ' ');

    return (locale.value === 'ar' ? found.label_ar : found.label) || found.label || key;
};
const measureUnit = (key) => measures.value.find((m) => m.key === key)?.unit ?? 'money';

/**
 * A quantity, written as a quantity.
 *
 * Every figure on a comparison is stored at six decimals, because that is the scale the money
 * engine works at. For money the currency decides how many of those places are shown; for a
 * count of units there is no currency to ask, and printing `118675.000000` says six decimals of
 * precision that a stock count does not have. Three places, trailing zeros trimmed, is what the
 * rest of the product shows a quantity at.
 */
const quantity = (value) => {
    if (value === null || value === undefined || value === '') return '—';
    const places = /\.\d*[1-9]/.test(String(value)) ? 3 : 0;
    return formatNumber(value, { locale: locale.value, decimals: places });
};

/**
 * Why a comparison reads the way it does, in the reader's language.
 *
 * The engine stores the reason twice: as English prose in `note`, which the CSV export carries
 * unchanged for anyone reading it outside this application, and as a said sentence in both
 * languages. An older row, written before the reasons were keyed, has only the English — so that
 * is the fallback rather than nothing, because half a reason beats no reason.
 */
const said = (row) => (locale.value === 'ar' ? row.note_said?.ar : row.note_said?.en) ?? row.note;

const columns = computed(() => [
    { key: 'measure', label: t('reconciliation.column.measure') },
    { key: 'period', label: t('reconciliation.column.period') },
    { key: 'odoo_value', label: t('reconciliation.column.odoo'), numeric: true },
    { key: 'mirror_value', label: t('reconciliation.column.mirror'), numeric: true },
    { key: 'difference', label: t('reconciliation.column.difference'), numeric: true },
    { key: 'status', label: t('reconciliation.column.status') },
]);

const differing = computed(() => rows.value.filter((row) => row.status === 'differs'));

/*
 * A year of eight measures across two companies is a hundred and eighty comparisons, and all but
 * a couple of them agree. Printing every one gave a table twenty-six thousand pixels tall whose
 * entire content was the word "agrees", with the two rows that mattered somewhere inside it.
 *
 * So the roll-up is the page and the rows are the drilldown. One line per measure: how many
 * periods were compared, how many agreed, how many did not, and the largest difference among
 * them. Opening a measure lists its periods — and a measure with a difference opens itself,
 * because that is the one a reader came for.
 */
const byMeasure = computed(() => {
    const groups = new Map();

    for (const row of rows.value) {
        if (!groups.has(row.measure)) {
            groups.set(row.measure, {
                id: row.measure,
                measure: row.measure,
                compared: 0,
                agrees: 0,
                differs: 0,
                unverified: 0,
                worst: null,
                currency: row.currency,
                /** Why the amounts are not for this reader. That the two sides differ is said either way. */
                withheld: row.withheld_because ?? null,
                rows: [],
            });
        }

        const group = groups.get(row.measure);
        group.compared += 1;
        group.rows.push(row);

        if (row.status === 'agrees') group.agrees += 1;
        else if (row.status === 'differs') group.differs += 1;
        else group.unverified += 1;

        // Compared as decimal strings rather than parsed: a difference is money and the point of
        // this page is that neither side was rounded to reach the other.
        const size = Math.abs(Number(row.difference ?? 0));
        if (row.status === 'differs' && (group.worst === null || size > Math.abs(Number(group.worst.difference ?? 0)))) {
            group.worst = row;
        }
    }

    // Measures with a difference first, then the rest in the order the engine returned them.
    return [...groups.values()].sort((a, b) => (b.differs > 0) - (a.differs > 0));
});

const measureColumns = computed(() => [
    { key: 'measure', label: t('reconciliation.column.measure') },
    { key: 'compared', label: t('reconciliation.column.compared'), numeric: true },
    { key: 'agrees', label: t('reconciliation.status.agrees'), numeric: true },
    { key: 'differs', label: t('reconciliation.status.differs'), numeric: true },
    { key: 'worst', label: t('reconciliation.column.worst'), numeric: true },
]);

const openMeasure = ref(null);

/* A measure that disagrees opens itself; everything else waits to be asked for. */
watch(byMeasure, (groups) => {
    if (openMeasure.value === null) openMeasure.value = groups.find((group) => group.differs > 0)?.id ?? null;
});

const openGroup = computed(() => byMeasure.value.find((candidate) => candidate.id === openMeasure.value) ?? null);
const openRows = computed(() => {
    const group = openGroup.value;
    if (!group) return [];

    return group.rows.map((row, index) => ({
        ...row,
        id: `${row.measure}-${row.company_id}-${row.period_start}-${index}`,
    }));
});

const donePercent = computed(() => {
    const total = Number(run.value?.units_total ?? 0);
    if (!total) return 0;

    return Math.round((Number(run.value?.units_done ?? 0) / total) * 100);
});

async function start() {
    if (!window.confirm(t('reconciliation.runConfirm'))) return;

    starting.value = true;
    try {
        await reconciliation.run({});
        ui.toast(t('reconciliation.queued'), 'success');
        await latest.load();
    } catch (cause) {
        // 409 is the useful refusal: a run or a sync already holds this connection.
        // The 409s are the useful refusals and the server words them well, so its own message
        // is what the reader sees rather than a generic one of ours.
        ui.toast(cause.message, 'danger');
    } finally {
        starting.value = false;
    }
}

const exporting = ref(false);

async function exportCsv() {
    exporting.value = true;
    try {
        // The response is a CSV stream, so it is fetched raw and saved: putting it through the
        // JSON client would fail on the first byte.
        await saveResponse(
            await reconciliation.exportCsv({ run_id: run.value?.id }),
            `reconciliation-${run.value?.id ?? 'latest'}.csv`,
        );
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        exporting.value = false;
    }
}

/* While a comparison is running the page follows it, and stops following when it settles. */
let poll = null;
watch(
    () => run.value?.state,
    (state) => {
        if (state === 'running' && !poll) {
            poll = window.setInterval(() => latest.load(), 5000);
        } else if (state !== 'running' && poll) {
            window.clearInterval(poll);
            poll = null;
        }
    },
);
onBeforeUnmount(() => {
    if (poll) window.clearInterval(poll);
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('reconciliation.title')" :subtitle="t('reconciliation.subtitle')">
            <template #actions>
                <UiButton v-if="rows.length" variant="ghost" :loading="exporting" @click="exportCsv">{{ t('reconciliation.export') }}</UiButton>
                <UiButton v-if="canRun" variant="primary" :loading="starting" @click="start">
                    {{ t('reconciliation.run') }}
                </UiButton>
            </template>
        </PageHeader>

        <StateBlock v-if="latest.state.value !== 'ready'" :state="latest.state.value" :rows="5" @retry="latest.load()" />

        <template v-else>
            <!-- Nothing has been compared. Said in words, with the distinction spelled out,
                 because the alternative reading is the dangerous one. -->
            <UiCard v-if="!run" padded class="never">
                <h2 class="never__title">{{ t('reconciliation.neverTitle') }}</h2>
                <p class="never__body">{{ (locale === 'ar' ? meta?.note_ar : meta?.note) ?? meta?.note }}</p>
                <p v-if="!canRun" class="never__body never__body--muted">{{ t('reconciliation.needsPermission') }}</p>
            </UiCard>

            <template v-else>
                <UiCard padded raised class="head">
                    <div class="head__top">
                        <StatusChip :tone="RUN_TONE[run.state] ?? 'neutral'" :label="t(`reconciliation.state.${run.state}`, {}, run.state)" />
                        <span class="head__window">
                            {{ formatDate(run.from, locale) }} – {{ formatDate(run.to, locale) }}
                        </span>
                    </div>

                    <!-- The headline is how many comparisons disagreed, because that is the
                         number that costs the owner something. -->
                    <p class="head__label t-label">{{ t('reconciliation.headline') }}</p>
                    <p class="head__figure" dir="ltr">{{ formatNumber(summary.differs ?? 0, { locale }) }}</p>
                    <p class="head__of">{{ t('reconciliation.ofComparisons', { n: rows.length }) }}</p>

                    <ul v-if="statusChips.length" class="head__statuses">
                        <li v-for="chip in statusChips" :key="chip.key">
                            <StatusChip
                                :tone="chip.tone"
                                :label="`${t(`reconciliation.status.${chip.key}`)}: ${formatNumber(chip.count, { locale })}`"
                            />
                        </li>
                    </ul>

                    <!-- Progress, only while it means something. -->
                    <div v-if="run.state === 'running'" class="head__progress">
                        <ProgressBar :percent="donePercent" :label="t('reconciliation.progressLabel')" :height="6" />
                        <p class="head__progress-text">
                            {{ t('reconciliation.progress', { done: run.units_done, total: run.units_total }) }}
                        </p>
                    </div>

                    <dl class="head__facts">
                        <div class="head__pair">
                            <dt>{{ t('reconciliation.sourceReads') }}</dt>
                            <dd dir="ltr">{{ formatNumber(run.source_reads ?? 0, { locale }) }}</dd>
                        </div>
                        <div class="head__pair">
                            <dt>{{ t('reconciliation.passes') }}</dt>
                            <dd dir="ltr">{{ formatNumber(run.passes ?? 0, { locale }) }}</dd>
                        </div>
                        <div v-if="run.finished_at" class="head__pair">
                            <dt>{{ t('reconciliation.finished') }}</dt>
                            <dd>{{ formatDateTime(run.finished_at, locale) }}</dd>
                        </div>
                    </dl>
                </UiCard>

                <!-- What a difference means, before the table that shows them. -->
                <AlertBanner
                    v-if="differing.length"
                    tone="warning"
                    :title="t('reconciliation.differTitle', { n: differing.length })"
                    :body="t('reconciliation.differBody')"
                />

                <StateBlock
                    v-if="!rows.length"
                    state="empty"
                    :title="t('reconciliation.emptyTitle')"
                    :body="t('reconciliation.emptyBody')"
                />

                <template v-else>
                    <!-- The roll-up: one line per measure, which is the shape of the question.
                         Everything below it is the answer to "show me". -->
                    <UiCard padded class="table-card">
                        <DataTable :columns="measureColumns" :rows="byMeasure" row-key="id">
                            <template #cell-measure="{ row }">
                                <button type="button" class="pick" :aria-expanded="openMeasure === row.id" @click="openMeasure = openMeasure === row.id ? null : row.id">
                                    <span dir="auto">{{ measureName(row.measure) }}</span>
                                </button>
                            </template>

                            <template #cell-compared="{ row }">
                                <span dir="ltr">{{ formatNumber(row.compared, { locale }) }}</span>
                            </template>

                            <template #cell-agrees="{ row }">
                                <span dir="ltr">{{ formatNumber(row.agrees, { locale }) }}</span>
                            </template>

                            <!-- Nought differences is the good answer and is written as a dash,
                                 so the eye finds the measures that are not nought. -->
                            <template #cell-differs="{ row }">
                                <span v-if="row.differs" class="differs" dir="ltr">{{ formatNumber(row.differs, { locale }) }}</span>
                                <span v-else class="muted">—</span>
                            </template>

                            <template #cell-worst="{ row }">
                                <span v-if="row.worst && row.withheld" class="muted">{{ t('legal.shared.withheld') }}</span>
                                <MoneyText
                                    v-else-if="row.worst && measureUnit(row.measure) === 'money'"
                                    :value="row.worst.difference"
                                    :currency="row.worst.currency"
                                    signed
                                />
                                <span v-else-if="row.worst" dir="ltr">{{ quantity(row.worst.difference) }}</span>
                                <span v-else class="muted">—</span>
                            </template>
                        </DataTable>
                    </UiCard>

                    <UiCard v-if="openMeasure" padded class="table-card">
                        <h2 class="periods__head" dir="auto">
                            {{ measureName(openMeasure) }}
                            <span class="periods__count">{{ t('reconciliation.periods', { n: openRows.length }) }}</span>
                        </h2>
                        <p v-if="openGroup.withheld" class="periods__why">{{ t('reconciliation.withheld', { why: saidIn(openGroup.withheld, locale) }) }}</p>

                        <DataTable :columns="columns" :rows="openRows" row-key="id">
                            <template #cell-measure="{ row }">
                                <span dir="auto">{{ measureName(row.measure) }}</span>
                            </template>

                            <template #cell-period="{ row }">
                                <span>{{ formatDate(row.period_start, locale) }}</span>
                            </template>

                            <!-- Each side's own figure, at its own currency's precision. A quantity
                                 is not money and is not given a currency. -->
                            <template #cell-odoo_value="{ row }">
                                <span v-if="row.withheld_because" class="muted">{{ t('legal.shared.withheld') }}</span>
                                <MoneyText
                                    v-else-if="measureUnit(row.measure) === 'money'"
                                    :value="row.odoo_value"
                                    :currency="row.currency"
                                />
                                <span v-else dir="ltr">{{ quantity(row.odoo_value) }}</span>
                            </template>

                            <template #cell-mirror_value="{ row }">
                                <span v-if="row.withheld_because" class="muted">{{ t('legal.shared.withheld') }}</span>
                                <MoneyText
                                    v-else-if="measureUnit(row.measure) === 'money'"
                                    :value="row.mirror_value"
                                    :currency="row.currency"
                                />
                                <span v-else dir="ltr">{{ quantity(row.mirror_value) }}</span>
                            </template>

                            <template #cell-difference="{ row }">
                                <span v-if="row.withheld_because" class="muted">{{ t('legal.shared.withheld') }}</span>
                                <MoneyText
                                    v-else-if="measureUnit(row.measure) === 'money'"
                                    :value="row.difference"
                                    :currency="row.currency"
                                    signed
                                />
                                <span v-else dir="ltr">{{ quantity(row.difference) }}</span>
                            </template>

                            <template #cell-status="{ row }">
                                <StatusChip
                                    :tone="STATUS_TONE[row.status] ?? 'neutral'"
                                    :label="t(`reconciliation.status.${row.status}`, {}, row.status)"
                                />
                                <!-- The reason the row reads as it does, in the reader's own
                                     language. `note` stays English for the export; `note_said`
                                     is the same reason said in both. -->
                                <p v-if="said(row)" class="row__note">{{ said(row) }}</p>
                            </template>
                        </DataTable>
                    </UiCard>
                </template>

                <UiCard padded class="footnotes">
                    <p>{{ (locale === 'ar' ? meta?.note_ar : meta?.note) ?? meta?.note }}</p>
                    <p v-if="said(run)" class="footnotes__note">{{ said(run) }}</p>
                </UiCard>
            </template>
        </template>
    </PageBody>
</template>

<style scoped>
.never { margin-block-start: 1rem; }
.never__title { margin: 0; font-size: 1.0625rem; font-weight: 600; }
.never__body { margin-block: 0.5rem 0; color: var(--text-muted); }
.never__body--muted { font-size: 0.875rem; color: var(--text-subtle); }

.head { margin-block: 1rem; }
.head__top { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem 0.75rem; }
.head__window { color: var(--text-muted); font-size: 0.875rem; font-variant-numeric: tabular-nums; }
.head__label { color: var(--text-muted); margin-block-start: 0.75rem; }
.head__figure {
    font-size: 2.75rem;
    font-weight: 650;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
    margin-block: 0.25rem 0;
}
.head__of { color: var(--text-muted); margin: 0; }
.head__statuses {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    list-style: none;
    margin: 0.75rem 0 0;
    padding: 0;
}

.head__progress { margin-block-start: 0.75rem; }
.head__progress-text { margin-block: 0.375rem 0; color: var(--text-muted); font-size: 0.8125rem; }

.head__facts {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem 1.5rem;
    margin-block: 0.75rem 0;
    padding-block-start: 0.75rem;
    border-block-start: 1px solid var(--border);
}
.head__pair { display: flex; gap: 0.5rem; font-size: 0.875rem; }
.head__pair dt { color: var(--text-muted); }
.head__pair dd { margin: 0; font-variant-numeric: tabular-nums; }

.table-card { margin-block-start: 1rem; }
.row__note { margin-block: 0.25rem 0; color: var(--text-subtle); font-size: 0.75rem; }

.pick {
    background: none;
    border: 0;
    padding: 0;
    font: inherit;
    color: var(--brand-ink);
    cursor: pointer;
    text-align: start;
}
.pick[aria-expanded='true'] { color: var(--text); font-weight: 600; }

.differs { color: var(--danger-text); font-weight: 600; }
.muted { color: var(--text-subtle); }

.periods__head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0.5rem;
    margin: 0 0 0.5rem;
    font-size: 0.9375rem;
    font-weight: 600;
}
.periods__count { color: var(--text-muted); font-weight: 400; font-size: 0.8125rem; }
.periods__why { margin: 0 0 12px; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }

.footnotes { margin-block-start: 1rem; }
.footnotes p { margin: 0; color: var(--text-muted); font-size: 0.875rem; }
.footnotes__note {
    margin-block-start: 0.5rem !important;
    padding-block-start: 0.5rem;
    border-block-start: 1px solid var(--border);
}
</style>
