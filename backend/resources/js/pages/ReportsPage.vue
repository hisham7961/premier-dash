<script setup>
/*
 * The Reports Centre — مركز التقارير.
 *
 * A list of reports on one side and one report on the other. Choosing a different report
 * re-renders this page; it does not navigate anywhere, which is what makes switching between
 * twenty reports feel like reading rather than loading.
 *
 * The catalogue is the server's. It holds only reports this reader may run, and each one says
 * whether the data behind it was ever imported. A report that cannot be answered is still
 * listed, marked, and when opened says why — the alternative is a report that silently
 * returns nothing, which reads as "no business this period".
 *
 * An analytical report hands its answer to the same AnalysisView the Statistics Centre and
 * the Data Explorer use, so the figure is rendered by one piece of code wherever it appears.
 * A record report is a table of declared columns.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import AnalysisView from '../components/AnalysisView.vue';
import AlertBanner from '../components/AlertBanner.vue';
import DataTable from '../components/DataTable.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import TablePager from '../components/TablePager.vue';
import UiCard from '../components/UiCard.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiSelect from '../components/UiSelect.vue';
import { exportsApi, reports as reportsApi } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore, TAX_PRESENTATIONS } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';

const { t, locale } = useI18n();
const filters = useFilterStore();
const auth = useAuthStore();
const ui = useUiStore();
const route = useRoute();
const router = useRouter();

const filterOpen = ref(false);
const chosen = ref(null);
const page = ref(1);
const perPage = ref(25);
const sort = ref(null);
const direction = ref(null);
const grouping = ref(null);
const grain = ref(null);
const view = ref('table');
const exporting = ref(null);

const catalogue = useResource((signal) => reportsApi.catalogue(filters.analyticsQuery, signal));
const answer = useResource((signal, options) => reportsApi.run(chosen.value, options, signal));

const categories = computed(() => catalogue.data.value?.data ?? []);
const everyReport = computed(() => categories.value.flatMap((category) => category.reports));
const report = computed(() => everyReport.value.find((entry) => entry.id === chosen.value) ?? null);
const result = computed(() => answer.data.value?.data ?? null);
const meta = computed(() => answer.data.value?.meta ?? null);

/** The server writes each sentence in both languages; show the reader's own. */
const inLocale = (object, key) => (object ? (locale.value === 'ar' ? object[`${key}_ar`] : object[key]) : null);

const label = (entry) => inLocale(entry, 'label') ?? entry?.id ?? '';
const unavailableReason = computed(() => inLocale(meta.value, 'unavailable_reason'));
const methodology = computed(() => inLocale(meta.value, 'methodology'));

const isRecords = computed(() => meta.value?.kind === 'records');
const columns = computed(() => result.value?.columns ?? []);

/*
 * A record table's columns, adapted for DataTable. The money and status cells are rendered by
 * slots below; everything else is the text the server sent.
 */
const tableColumns = computed(() =>
    columns.value.map((column) => ({
        key: column.id,
        label: inLocale(column, 'label'),
        sortable: Boolean(column.sort),
        sortKey: column.sort,
        align: isNumeric(column) ? 'end' : 'start',
        numeric: isNumeric(column),
        // A date is one value. Broken over two lines it doubles the row height and reads as
        // two values, which on a phone is most of what a reader can see.
        nowrap: column.type === 'date' || column.type === 'status',
        mono: column.type === 'text' && /number|sku|document|reference/.test(column.id),
    })),
);

/** The caveats the visible columns carry, which is not the same as the report's own. */
const columnNotes = computed(() =>
    columns.value.map((column) => inLocale(column, 'note')).filter(Boolean),
);

const rows = computed(() =>
    (result.value?.rows ?? []).map((row, index) => ({ id: `${index}`, ...row })),
);

/*
 * Whether there is an answer to draw. A report still loading has no meta yet and is drawn,
 * because the table is where its loading state lives; a report the server says it cannot
 * answer is not, because the banner above has already said so.
 */
const answerable = computed(() => meta.value?.available !== false);

function isNumeric(column) {
    return ['money', 'quantity', 'count', 'percent', 'decimal'].includes(column.type);
}

/*
 * How many decimals a figure has, taken from the figure itself.
 *
 * The server rounded it to its own currency's precision before sending it — three for a
 * Kuwaiti dinar, two for a dirham — so counting its decimals shows exactly what the server
 * said. Deciding precision again in the browser is how a table and a file end up disagreeing
 * about the same amount.
 */
function decimalsOf(value) {
    const text = value === null || value === undefined ? '' : String(value);
    const fraction = text.split('.')[1];

    return fraction ? fraction.length : 0;
}

function currencyOf(row, column) {
    return column.currency_from ? (row[column.currency_from] ?? null) : (meta.value?.currency ?? null);
}

/*
 * Whether a money cell prints its own currency code.
 *
 * Several record reports mix currencies and declare a Currency column of their own, so the
 * code would otherwise be printed twice on every row — once beside the figure and once in
 * the column next to it. Where that column is on screen the figure goes bare; where it is
 * not — a report that never declared one, or a reader whose permissions removed it — the
 * code stays beside the figure, because a bare amount in a business that trades in five
 * currencies is a guess waiting to be made.
 */
const visibleColumnIds = computed(() => new Set(columns.value.map((column) => column.id)));

function showsCurrency(column) {
    return !(column.currency_from && visibleColumnIds.value.has(column.currency_from));
}

/** Only the swaps this report declares. The server drops anything else, so offering it would lie. */
const groupingOptions = computed(() => {
    const optional = report.value?.optional_dimensions ?? [];
    if (!optional.length) return [];

    // The first option is the report's own grouping, named. Inside a field already labelled
    // "Group by", an option that repeats "Group by" is noise.
    return [
        { value: '', label: (report.value?.dimensions ?? []).map((id) => t(`dimension.${id}`)).join(' · ') },
        ...optional.map((id) => ({ value: id, label: t(`dimension.${id}`) })),
    ];
});

const grainOptions = computed(() => {
    const grains = meta.value?.grains ?? catalogue.data.value?.meta?.grains ?? [];
    if (!report.value?.filters?.includes('grain')) return [];

    return grains.map((entry) => ({ value: entry.id, label: locale.value === 'ar' ? entry.ar : entry.en }));
});

const taxOptions = computed(() =>
    TAX_PRESENTATIONS.map((id) => ({ value: id, label: t(`taxPresentation.${id}`) })),
);

const viewOptions = computed(() => {
    const declared = report.value?.visualisation ?? 'table';
    const options = [{ value: 'table', label: t('explorer.view.table') }];
    if (isRecords.value) return options;

    if (meta.value?.grain) {
        options.push({ value: 'line', label: t('explorer.view.line') });
        options.push({ value: 'area', label: t('explorer.view.area') });
    } else {
        options.push({ value: 'bar', label: t('explorer.view.bar') });
        options.push({ value: 'donut', label: t('explorer.view.donut') });
    }

    return options.some((option) => option.value === declared)
        ? options
        : [...options, { value: declared, label: t(`explorer.view.${declared}`, {}, declared) }];
});

function options() {
    return {
        ...filters.analyticsQuery,
        page: page.value,
        per_page: perPage.value,
        ...(sort.value ? { sort: sort.value, direction: direction.value ?? 'desc' } : {}),
        ...(grouping.value ? { dimensions: [grouping.value] } : {}),
        ...(grain.value ? { grain: grain.value } : {}),
    };
}

async function run() {
    if (!chosen.value) return;
    await answer.load(options());
}

function open(entry) {
    if (chosen.value === entry.id) return;

    chosen.value = entry.id;
    page.value = 1;
    sort.value = null;
    direction.value = null;
    grouping.value = null;
    grain.value = null;
    /*
     * A series opens as the shape it makes; a ranking opens as its figures. Both are one
     * click from the other. A report's job is the numbers — a bar chart with no values on it
     * sends the reader to the axis to estimate what they came to read.
     */
    view.value = entry.grain || entry.auto_grain ? (entry.visualisation ?? 'line') : 'table';
    answer.data.value = null;

    // The report is in the address, so a link to "receivables ageing, last quarter" opens on
    // that report rather than on whatever the recipient last looked at.
    router.replace({ name: 'reports', query: { ...route.query, report: entry.id } });
    run();
}

function onSort(event) {
    const column = columns.value.find((entry) => entry.id === event.sort || entry.sort === event.sort);
    sort.value = column?.sort ?? event.sort;
    direction.value = event.direction;
    page.value = 1;
    run();
}

function setPage(next) {
    page.value = next;
    run();
}

function setPerPage(size) {
    perPage.value = size;
    page.value = 1;
    run();
}

async function exportAs(format) {
    exporting.value = format;

    try {
        await exportsApi.create({
            report: chosen.value,
            format,
            range: filters.range,
            from: filters.start,
            to: filters.end,
            ...(filters.currency ? { currency: filters.currency } : {}),
        });
        ui.toast(t('reports.exportQueued'), 'success');
    } catch (cause) {
        ui.toast(cause?.message ?? t('reports.exportFailed'), 'danger');
    } finally {
        exporting.value = null;
    }
}

onMounted(async () => {
    await catalogue.load();

    const wanted = route.query.report ? String(route.query.report) : null;
    const entry = everyReport.value.find((candidate) => candidate.id === wanted);

    if (entry) open(entry);
});

watch(() => filters.analyticsQuery, () => {
    catalogue.load();
    if (chosen.value) {
        page.value = 1;
        run();
    }
}, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('reports.title')" :subtitle="t('reports.subtitle')" show-range @open-filters="filterOpen = true" />

        <StateBlock v-if="catalogue.blocked.value" :state="catalogue.state.value" @retry="catalogue.load" />
        <StateBlock v-else-if="catalogue.state.value === 'loading' && !categories.length" state="loading" :rows="8" />

        <div v-else class="layout">
            <!-- The catalogue. A list, not a grid of cards: twenty reports in one glance. -->
            <nav class="rail" :aria-label="t('reports.catalogue')">
                <section v-for="category in categories" :key="category.id" class="rail__group">
                    <h2 class="t-overline rail__heading">{{ inLocale(category, 'label') }}</h2>
                    <ul class="rail__list">
                        <li v-for="entry in category.reports" :key="entry.id">
                            <button
                                type="button"
                                class="rail__item"
                                :class="{ 'rail__item--on': entry.id === chosen, 'rail__item--off': !entry.available }"
                                :aria-current="entry.id === chosen ? 'true' : undefined"
                                @click="open(entry)"
                            >
                                <span class="rail__name">{{ label(entry) }}</span>
                                <span v-if="!entry.available" class="rail__flag">{{ t('reports.unavailable') }}</span>
                            </button>
                        </li>
                    </ul>
                </section>
            </nav>

            <!-- The report. -->
            <div class="main">
                <StateBlock
                    v-if="!chosen"
                    state="empty"
                    :title="t('reports.pickTitle')"
                    :body="t('reports.pickBody')"
                    :retryable="false"
                />

                <template v-else>
                    <UiCard :title="label(report)" :subtitle="inLocale(report, 'description')">
                        <template #actions>
                            <span class="t-label export-label">{{ t('reports.export') }}</span>
                            <UiButton
                                v-for="format in (meta?.formats ?? [])"
                                :key="format"
                                variant="ghost"
                                size="sm"
                                :disabled="!auth.can('reports.export') || meta?.available === false"
                                :loading="exporting === format"
                                @click="exportAs(format)"
                            >
                                {{ format.toUpperCase() }}
                            </UiButton>
                        </template>

                        <AlertBanner
                            v-if="meta && meta.available === false"
                            tone="warning"
                            :title="t('reports.unavailableHere')"
                            :body="unavailableReason"
                        />

                        <div v-if="groupingOptions.length || grainOptions.length || report?.responds_to_tax || viewOptions.length > 1" class="controls">
                            <UiField v-if="groupingOptions.length" :label="t('reports.grouping')">
                                <UiSelect
                                    :model-value="grouping ?? ''"
                                    :options="groupingOptions"
                                    @update:model-value="grouping = $event || null; page = 1; run()"
                                />
                            </UiField>
                            <UiField v-if="grainOptions.length" :label="t('reports.bucket')">
                                <UiSelect
                                    :model-value="grain ?? (meta?.grain ?? '')"
                                    :options="grainOptions"
                                    @update:model-value="grain = $event || null; page = 1; run()"
                                />
                            </UiField>
                            <UiField v-if="report?.responds_to_tax" :label="t('reports.tax')">
                                <UiSelect :model-value="filters.tax" :options="taxOptions" @update:model-value="filters.setTax($event)" />
                            </UiField>
                            <UiField v-if="viewOptions.length > 1" :label="t('reports.viewLabel')">
                                <UiSelect v-model="view" :options="viewOptions" />
                            </UiField>
                        </div>

                        <p v-if="methodology" class="t-body-sm note">{{ methodology }}</p>
                        <p v-for="(line, index) in columnNotes" :key="index" class="t-body-sm note">{{ line }}</p>
                    </UiCard>

                    <!--
                      A report its sources cannot answer shows the banner above and nothing
                      else: an empty table under it would repeat the same sentence a second
                      time, and a pager over no rows reads as a page that failed to load.
                    -->
                    <!-- A record report: declared columns, server-side sorting over the whole set. -->
                    <UiCard v-if="isRecords && answerable" :padded="false">
                        <DataTable
                            :columns="tableColumns"
                            :rows="rows"
                            :sort="meta?.sort"
                            :direction="meta?.direction"
                            :loading="answer.isLoading.value"
                            :error="answer.blocked.value"
                            :empty-text="meta?.available === false ? unavailableReason : t('reports.noRows')"
                            @sort="onSort"
                            @retry="run"
                        >
                            <template v-for="column in columns" :key="column.id" #[`cell-${column.id}`]="{ row }">
                                <MoneyText
                                    v-if="column.type === 'money'"
                                    :value="row[column.id]"
                                    :currency="currencyOf(row, column)"
                                    :decimals="decimalsOf(row[column.id])"
                                    :show-currency="showsCurrency(column)"
                                />
                                <StatusChip
                                    v-else-if="column.type === 'status' && row[column.id]"
                                    tone="neutral"
                                    :label="t(`status.${column.status_set}.${row[column.id]}`, {}, row[column.id])"
                                />
                                <span v-else-if="column.type === 'date'">{{ formatDate(row[column.id], locale) }}</span>
                                <bdi v-else>{{ row[column.id] ?? '—' }}</bdi>
                            </template>
                        </DataTable>

                        <template v-if="rows.length" #footer>
                            <TablePager :meta="meta" @page="setPage" @per-page="setPerPage" />
                        </template>
                    </UiCard>

                    <!-- An analytical report: the engine's own answer, rendered by the one renderer. -->
                    <UiCard v-else-if="answerable" :padded="false">
                        <AnalysisView
                            :result="result"
                            :meta="meta"
                            :view="view"
                            :sort="meta?.sort"
                            :direction="meta?.direction"
                            :loading="answer.isLoading.value"
                            :error="answer.blocked.value"
                            :conditions="false"
                            @sort="onSort"
                            @retry="run"
                        />

                        <template #footer>
                            <TablePager :meta="meta" @page="setPage" @per-page="setPerPage" />
                        </template>
                    </UiCard>

                    <p v-if="meta?.generated_at" class="t-body-sm stamp">
                        {{ t('reports.generated', { at: formatDate(meta.generated_at, locale) }) }}
                    </p>
                </template>
            </div>
        </div>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.layout {
    display: grid;
    gap: 16px;
    grid-template-columns: 1fr;
    align-items: start;
}
@media (min-width: 1040px) {
    .layout { grid-template-columns: 248px minmax(0, 1fr); }
    .rail { position: sticky; top: 12px; }
}

/*
 * The catalogue is a list with a rule down one side, not a column of cards. Twenty reports as
 * twenty cards is five screens of scrolling to find the one you wanted.
 */
.rail {
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    background: var(--surface);
    padding: 6px;
    max-height: calc(100vh - 32px);
    overflow-y: auto;
}
.rail__group + .rail__group { margin-top: 4px; border-top: 1px solid var(--border); padding-top: 4px; }
.rail__heading {
    color: var(--text-muted);
    padding: 8px 10px 4px;
    margin: 0;
}
.rail__list { list-style: none; margin: 0; padding: 0; }
.rail__item {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 8px;
    width: 100%;
    padding: 7px 10px;
    border: 0;
    border-radius: var(--radius-sm);
    background: transparent;
    color: var(--text);
    font: inherit;
    text-align: start;
    cursor: pointer;
}
.rail__item:hover { background: var(--surface-muted); }
.rail__item:focus-visible { outline: 2px solid var(--focus); outline-offset: -2px; }
.rail__item--on {
    background: var(--accent-soft);
    color: var(--accent-strong);
    font-weight: 600;
}
.rail__item--off .rail__name { color: var(--text-muted); }
.rail__flag {
    flex: none;
    font-size: 0.72rem;
    color: var(--text-muted);
    white-space: nowrap;
}

.main { display: grid; gap: 16px; }

.controls {
    display: grid;
    gap: 10px;
    grid-template-columns: 1fr;
    margin-top: 12px;
}
@media (min-width: 720px) {
    .controls { grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); }
}

.note {
    color: var(--text-muted);
    margin: 10px 0 0;
    max-width: 92ch;
}
.stamp { color: var(--text-muted); margin: 0; }
.export-label { color: var(--text-muted); align-self: center; margin-inline-end: 2px; }
</style>
