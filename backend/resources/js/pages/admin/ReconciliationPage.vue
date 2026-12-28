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
 * It is always one Odoo account that is compared, with its own server. So the page opens on the account
 * of the company its reader was looking at, names it, and asks for that account's companies: several
 * together only where the reader may see several together.
 *
 * Running one does spend the owner's Odoo capacity, which is why it is a button with a
 * confirmation and a budget stated in the confirmation, and not something a page load does.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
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
import UiSelect from '../../components/UiSelect.vue';
import { parseConnectionId } from '../../components/odoo/connections.js';
import { reconciliation } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../lib/format.js';
import { asWritten, saidIn } from '../../lib/bilingual.js';
import { saveResponse } from '../../lib/download.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const filters = useFilterStore();
const ui = useUiStore();
const route = useRoute();
const router = useRouter();

const accountOf = (companyId) => auth.companies.find((company) => company.id === companyId)?.odoo_connection?.id ?? null;

/** The account compared here. Null leaves the choice to the server, which names the one it took. */
const accountId = ref(parseConnectionId(route.query.connection) ?? accountOf(filters.companies[0]));
/** The one company shown to a reader who may not see several together. */
const companyId = ref(null);

const latest = useResource((signal) => reconciliation.latest(asked(), signal));

const data = computed(() => latest.data.value?.data ?? null);
const account = computed(() => data.value?.account ?? null);
const accountOptions = computed(() => (data.value?.accounts ?? []).map((one) => ({
    value: String(one.id),
    label: one.is_active ? one.name : t('admin.sync.accountOff', { name: one.name }),
})));

/* The companies of an account this reader may see, as the server names them or, before it has
   answered, as the session knows them. */
function companiesOf(id) {
    return data.value?.accounts?.find((one) => one.id === id)?.companies
        ?? auth.companies.filter((company) => company.odoo_connection?.id === id);
}

function shownOf(id) {
    const own = companiesOf(id);
    if (auth.can('reports.view_combined')) return own;

    const one = own.find((company) => company.id === companyId.value)
        ?? own.find((company) => filters.companies.includes(company.id))
        ?? own[0];

    return one ? [one] : [];
}

/** What every request of this page names: the account, and which of its companies. */
function asked() {
    if (accountId.value === null) return {};
    const companies = shownOf(accountId.value).map((company) => company.id);

    return { connection_id: accountId.value, ...(companies.length ? { companies } : {}) };
}

const own = computed(() => companiesOf(account.value?.id));
const shown = computed(() => shownOf(account.value?.id));
const companyOptions = computed(() => (shown.value.length < own.value.length
    ? own.value.map((company) => ({ value: String(company.id), label: company.name }))
    : []));

function chooseAccount(value) {
    const id = parseConnectionId(value);
    if (id === null || id === (accountId.value ?? account.value?.id)) return;

    accountId.value = id;
    companyId.value = null;
    refusal.value = null;
    openMeasure.value = null;
    router.replace({ query: { ...route.query, connection: String(id) } });
    latest.load();
}

function chooseCompany(value) {
    accountId.value = account.value?.id ?? accountId.value;
    companyId.value = parseConnectionId(value);
    openMeasure.value = null;
    latest.load();
}

watch(() => route.query.connection, chooseAccount);
latest.load();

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

/* Its own column where the rows are of more than one, and each company adds up on its own. */
const several = computed(() => new Set(rows.value.map((row) => row.company_id)).size > 1);
const companyColumn = computed(() => (several.value ? [{ key: 'company_name', label: t('reconciliation.column.company') }] : []));

const columns = computed(() => [
    { key: 'measure', label: t('reconciliation.column.measure') },
    ...companyColumn.value,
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
 * So the roll-up is the page and the rows are the drilldown. One line per measure and company: how
 * many periods were compared, how many agreed, how many did not, and the largest difference among
 * them. Two companies are two lines, because the larger of two differences in two currencies is no
 * figure at all. Opening a line lists its periods, and one with a difference opens itself, because
 * that is the one a reader came for.
 */
const byMeasure = computed(() => {
    const groups = new Map();

    for (const row of rows.value) {
        const key = `${row.measure}:${row.company_id}`;
        if (!groups.has(key)) {
            groups.set(key, {
                id: key,
                measure: row.measure,
                company_name: row.company_name ?? null,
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

        const group = groups.get(key);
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
    ...companyColumn.value,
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

/** A comparison with nothing in it for this reader: whose companies they are, or how far it came. */
const emptyBecause = computed(() => {
    if (!own.value.length) return t('reconciliation.emptyNoCompany');
    if (run.value?.state === 'running') return t('reconciliation.emptySoFar');

    return t('reconciliation.emptyBody', { companies: formatList(shown.value.map((company) => asWritten(company.name)), locale.value) });
});

const donePercent = computed(() => {
    const total = Number(run.value?.units_total ?? 0);
    if (!total) return 0;

    return Math.round((Number(run.value?.units_done ?? 0) / total) * 100);
});

/** Why the last one asked for did not begin, in the server's words, until another is asked for. */
const refusal = ref(null);

async function start() {
    const name = asWritten(account.value?.name);
    if (!window.confirm(t('reconciliation.runConfirm', { name }))) return;

    starting.value = true;
    refusal.value = null;
    try {
        await reconciliation.run({ connection_id: account.value?.id });
        ui.toast(t('reconciliation.queued'), 'success');
        await latest.load();
    } catch (cause) {
        // Another one is running, the account is being read, or its setup is not done.
        if ([409, 422].includes(cause?.status)) refusal.value = cause.message;
        else ui.toast(cause.message, 'danger');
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
            await reconciliation.exportCsv({ ...asked(), connection_id: account.value?.id, run_id: run.value?.id }),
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
                <template v-if="accountOptions.length > 1">
                    <label class="sr-only" for="compared-account">{{ t('admin.sync.account') }}</label>
                    <UiSelect
                        id="compared-account"
                        class="choice"
                        :model-value="String(account?.id ?? '')"
                        :options="accountOptions"
                        :disabled="starting"
                        @update:model-value="chooseAccount"
                    />
                </template>
                <template v-if="companyOptions.length">
                    <label class="sr-only" for="compared-company">{{ t('reconciliation.column.company') }}</label>
                    <UiSelect
                        id="compared-company"
                        class="choice"
                        :model-value="String(shown[0]?.id ?? '')"
                        :options="companyOptions"
                        @update:model-value="chooseCompany"
                    />
                </template>
                <UiButton v-if="rows.length" variant="ghost" :loading="exporting" @click="exportCsv">{{ t('reconciliation.export') }}</UiButton>
                <UiButton v-if="canRun" variant="primary" :loading="starting" @click="start">
                    {{ t('reconciliation.run') }}
                </UiButton>
            </template>
        </PageHeader>

        <StateBlock v-if="latest.state.value !== 'ready'" :state="latest.state.value" :rows="5" @retry="latest.load()" />

        <template v-else>
            <AlertBanner v-if="refusal" class="refusal" tone="warning" :title="t('reconciliation.notStarted')" :body="refusal" />

            <!-- Nothing has been compared. Said in words, with the distinction spelled out,
                 because the alternative reading is the dangerous one. -->
            <UiCard v-if="!run" padded class="never">
                <p class="whose"><bdi>{{ account?.name }}</bdi></p>
                <h2 class="never__title">{{ t('reconciliation.neverTitle') }}</h2>
                <p class="never__body">{{ (locale === 'ar' ? meta?.note_ar : meta?.note) ?? meta?.note }}</p>
                <p v-if="!canRun" class="never__body never__body--muted">{{ t('reconciliation.needsPermission') }}</p>
            </UiCard>

            <template v-else>
                <UiCard padded raised class="head">
                    <!-- Whose books: a second account looks exactly like the first without this line. -->
                    <p class="whose">
                        <bdi>{{ account?.name }}</bdi>
                        <span v-if="shown.length" class="whose__companies">{{ formatList(shown.map((company) => asWritten(company.name)), locale) }}</span>
                    </p>
                    <div class="head__top">
                        <StatusChip v-if="account?.is_demo" tone="warning" :label="t('admin.odoo.providerMock')" />
                        <StatusChip v-if="account?.is_active === false" tone="neutral" :label="t('admin.odoo.accountDisabled')" />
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
                    :body="emptyBecause"
                    :retryable="false"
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

                    <UiCard v-if="openGroup" padded class="table-card">
                        <h2 class="periods__head" dir="auto">
                            {{ measureName(openGroup.measure) }}
                            <bdi v-if="several">{{ openGroup.company_name }}</bdi>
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
                    <p v-if="run.note" class="footnotes__note">{{ (locale === 'ar' ? run.note_ar : run.note) ?? run.note }}</p>
                </UiCard>
            </template>
        </template>
    </PageBody>
</template>

<style scoped>
.never { margin-block-start: var(--space-4); }
.never__title { margin: 0; font-size: var(--type-3); font-weight: 500; }
.never__body { margin-block: var(--space-2) 0; color: var(--text-muted); }
.never__body--muted { font-size: var(--type-1); color: var(--text-subtle); }

.choice { width: auto; min-width: 180px; }
.refusal { margin-block-start: var(--space-4); }
.whose { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0 0 var(--space-2); font-weight: 500; }
.whose__companies { color: var(--text-muted); font-weight: 400; }

.head { margin-block: var(--space-4); }
.head__top { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.head__window { color: var(--text-muted); font-size: var(--type-1); font-variant-numeric: tabular-nums; }
.head__label { color: var(--text-muted); margin-block-start: var(--space-3); }
.head__figure {
    font-size: var(--type-6);
    font-weight: 500;
    line-height: var(--leading-tight);
    font-variant-numeric: tabular-nums;
    margin-block: var(--space-1) 0;
}
.head__of { color: var(--text-muted); margin: 0; }
.head__statuses {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2);
    list-style: none;
    margin: var(--space-3) 0 0;
    padding: 0;
}

.head__progress { margin-block-start: var(--space-3); }
.head__progress-text { margin-block: var(--space-2) 0; color: var(--text-muted); font-size: var(--type-1); }

.head__facts {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1) var(--space-5);
    margin-block: var(--space-3) 0;
    padding-block-start: var(--space-3);
    border-block-start: 1px solid var(--border);
}
.head__pair { display: flex; gap: var(--space-2); font-size: var(--type-1); }
.head__pair dt { color: var(--text-muted); }
.head__pair dd { margin: 0; font-variant-numeric: tabular-nums; }

.table-card { margin-block-start: var(--space-4); }
.row__note { margin-block: var(--space-1) 0; color: var(--text-subtle); font-size: var(--type-0); }

.pick {
    background: none;
    border: 0;
    padding: 0;
    font: inherit;
    color: var(--brand-ink);
    cursor: pointer;
    text-align: start;
}
.pick[aria-expanded='true'] { color: var(--text); font-weight: 500; }

.differs { color: var(--danger-text); font-weight: 500; }
.muted { color: var(--text-subtle); }

.periods__head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--space-2);
    margin: 0 0 var(--space-2);
    font-size: var(--type-2);
    font-weight: 500;
}
.periods__count { color: var(--text-muted); font-weight: 400; font-size: var(--type-1); }
.periods__why { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }

.footnotes { margin-block-start: var(--space-4); }
.footnotes p { margin: 0; color: var(--text-muted); font-size: var(--type-1); }
.footnotes__note {
    margin-block-start: var(--space-2) !important;
    padding-block-start: var(--space-2);
    border-block-start: 1px solid var(--border);
}
</style>
