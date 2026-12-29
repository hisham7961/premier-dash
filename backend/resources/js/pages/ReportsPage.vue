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
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ClosedPart from '../components/ClosedPart.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import AskButton from '../components/AskButton.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FilterBar from '../components/legal/FilterBar.vue';
import FileNeeds from '../components/FileNeeds.vue';
import AnalysisView from '../components/AnalysisView.vue';
import AlertBanner from '../components/AlertBanner.vue';
import DataTable from '../components/DataTable.vue';
import ColumnsMenu from '../components/records/ColumnsMenu.vue';
import FadedEnds from '../components/records/FadedEnds.vue';
import LedgerTable from '../components/LedgerTable.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import FigureText from '../components/ui/FigureText.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import Against from '../components/records/Against.vue';
import Lanes from '../components/records/Lanes.vue';
import Party from '../components/records/Party.vue';
import ReportHead from '../components/reports/ReportHead.vue';
import { formatDecimal } from '../lib/money.js';
import { inView } from '../lib/share.js';
import StatementTable from '../components/StatementTable.vue';
import PartsBand from '../components/records/PartsBand.vue';
import Sides from '../components/records/Sides.vue';
import Waterfall from '../components/charts/Waterfall.vue';
import StatusChip from '../components/StatusChip.vue';
import TablePager from '../components/TablePager.vue';
import UiCard from '../components/UiCard.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiSelect from '../components/UiSelect.vue';
import UiInput from '../components/UiInput.vue';
import ScheduleFields from '../components/ScheduleFields.vue';
import UiModal from '../components/UiModal.vue';
import { isolateFigures } from '../components/figureText.js';
import {
    analytics,
    exportsApi,
    reports as reportsApi,
    reportSchedules as schedulesApi,
    savedReports as savedApi,
} from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useShownColumns } from '../composables/useShownColumns.js';
import { useFilterStore, TAX_PRESENTATIONS } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useOpenable } from '../composables/useOpenable.js';
import { isOfAView, planFrom, planned } from '../lib/reportSchedule.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatFacts } from '../lib/format.js';
import { isLack, LEDGER, RECORDS, STATEMENT, passageOf, shapeOf, sidesOf } from '../lib/reportShape.js';
import { agesOf } from '../lib/owedByAge.js';
import { definitionFrom, stateFrom } from '../lib/savedReport.js';
import UiIcon from '../components/UiIcon.vue';

const { t, locale } = useI18n();
const filters = useFilterStore();
const auth = useAuthStore();
const ui = useUiStore();
const route = useRoute();
const router = useRouter();

const filterOpen = ref(false);
const chosen = ref(null);
/** A link named what to open, and it has not been opened yet. */
const following = ref(Boolean(route.query.saved || route.query.report));
const page = ref(1);
const perPage = ref(25);
const sort = ref(null);
const direction = ref(null);
const grouping = ref(null);
const grain = ref(null);
const view = ref('table');
const exporting = ref(null);

const saveOpen = ref(false);
const saveName = ref('');
const saveDescription = ref('');
const saveShared = ref(false);
const saving = ref(false);

const scheduleOpen = ref(false);
const plan = ref(planFrom());
/** The page of the connectivity center a delivery is about, or null where it is of a report. */
const planOfAView = ref(null);
const schedulingId = ref(null);
const scheduling = ref(false);

/*
 * The saved setup being read, if any.
 *
 * A saved setup stays open until a plain report is picked, so paging and re-sorting inside
 * one keep going through the saved endpoint — which resolves the report's permission again
 * on every call. A setup somebody shared therefore stops answering the moment the access
 * behind it is withdrawn, rather than at the next reload.
 */
const openedSaved = ref(null);

const catalogue = useResource((signal) => reportsApi.catalogue(filters.analyticsQuery, signal));
const answer = useResource((signal, options) => (openedSaved.value
    ? savedApi.run(openedSaved.value, options, signal)
    : reportsApi.run(chosen.value, options, signal)));
const savedSetups = useResource((signal) => savedApi.list(null, signal));
const schedules = useResource((signal) => schedulesApi.list(null, signal));

const categories = computed(() => catalogue.data.value?.data ?? []);

/*
 * A way in, for a reader arriving at the field before anything is chosen: the first report that can be run on each of
 * the first shelves. No shelf is ranked above another and no report is called a favourite — it is the order the server
 * sends the catalogue in, one from each, so that pressing something is nearer than reading a list of thirty.
 */
const waysIn = computed(() => categories.value
    .map((category) => category.reports?.find((entry) => entry.available) ?? null)
    .filter(Boolean)
    .slice(0, 4));
const everyReport = computed(() => categories.value.flatMap((category) => category.reports));
const report = computed(() => everyReport.value.find((entry) => entry.id === chosen.value) ?? null);
const result = computed(() => answer.data.value?.data ?? null);
const meta = computed(() => answer.data.value?.meta ?? null);

/** The server writes each sentence in both languages; show the reader's own. */
const inLocale = (object, key) => (object ? (locale.value === 'ar' ? object[`${key}_ar`] : object[key]) : null);

const label = (entry) => inLocale(entry, 'label') ?? entry?.id ?? '';
const unavailableReason = computed(() => inLocale(meta.value, 'unavailable_reason'));
const methodology = computed(() => inLocale(meta.value, 'methodology'));
/* What is not known about the rows of this period, which no column of theirs can say. */
const remarks = computed(() => (meta.value?.remarks ?? []).map((said) => said[locale.value === 'ar' ? 'ar' : 'en']));

/*
 * A column this reader's role does not open, named rather than silently absent. The server
 * drops the dimension from the question and the header and says so in `withheld_dimensions`;
 * printing nothing here would leave a reader comparing two exports unable to tell a column that
 * is missing from one that was never asked for. Empty for anyone holding the permission, so the
 * owner sees nothing new. The reason code is one the dictionary already translates.
 */
const withheldDimensions = computed(() =>
    (meta.value?.withheld_dimensions ?? []).map((entry) => ({
        id: entry.id,
        text: `${label(entry)} — ${t(`metric.reason.${entry.reason}`)}`,
    })),
);

const isRecords = computed(() => meta.value?.kind === 'records');
/*
 * With one company chosen, a column naming it would say the same thing on every row, and on a
 * phone would head every card with it. The company is named above the report already.
 */
const columns = computed(() => (result.value?.columns ?? []).filter((column) => shape.value !== RECORDS || column.id !== 'company' || filters.companies.length !== 1));

const shape = computed(() => shapeOf(result.value?.columns ?? []));

/** Where a row came from, when that is something this reader can open. */
const opens = useOpenable();
function documentOf({ source }) {
    if (source?.type === 'page') return opens(source.page);

    return source?.type === 'invoice' ? opens({ name: 'invoice', params: { id: source.id } }) : null;
}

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
        share: column === moneyColumn.value ? inView(rows.value, (row) => row[column.id], (row) => currencyOf(row, column)) : undefined,
        hue: column === moneyColumn.value ? 'azure' : undefined,
        // A date is one value. Broken over two lines it doubles the row height and reads as
        // two values, which on a phone is most of what a reader can see.
        nowrap: column.type === 'date' || column.type === 'status',
        // A sentence this platform wrote — a quality finding, a remediation — needs a reading
        // measure, not an equal share of a nine-column table.
        prose: Boolean(column.localised) && !column.leads,
        primary: Boolean(column.leads),
        mono: column.type === 'text' && /number|sku|document|reference/.test(column.id),
    })),
);

/** The columns of a register or a table of figures, chosen for each report by itself; a statement and a ledger are read whole. */
const choice = useShownColumns(() => `report:${report.value?.id ?? ''}`, tableColumns, () => columns.value.find(({ sort: by }) => by && by === meta.value?.sort)?.id);
const choosesColumns = computed(() => isRecords.value && answerable.value && ![STATEMENT, LEDGER].includes(shape.value) && rows.value.length > 0 && tableColumns.value.length > 3);

/*
 * The answers of a statement, drawn in its head: its own totals of this period with those of the one before. One owner's books in one
 * currency only, and only where there are few enough to be read as one picture.
 */
const answers = computed(() => {
    const totals = shape.value === STATEMENT ? rows.value.filter((row) => row.level === 'total' && row.amount != null) : [];
    const isOne = new Set(totals.map((row) => JSON.stringify([row.company, row.currency]))).size === 1;

    return isOne && totals.length >= 2 && totals.length <= 7
        ? totals.map((row) => ({ key: row.id, name: inLocale(row, 'line'), now: row.amount, before: row.prior ?? null, currency: row.currency }))
        : [];
});
/** A statement of one owner in one currency, whose head may be drawn. */
const isOneBook = computed(() => shape.value === STATEMENT && new Set(rows.value.filter((row) => row.amount != null).map((row) => JSON.stringify([row.company, row.currency]))).size === 1);
const inMoney = computed(() => rows.value.find((row) => row.currency)?.currency ?? '');
const partOf = (row, hue) => ({ key: row.id, name: inLocale(row, 'line'), value: row.amount, hue });
/** A balance sheet is two sides of the same length: what is owned in its groups, and what is owed with what is the owners'. */
const HELD = { 'Bank and cash': 'azure', 'Customer receivables': 'orchid', 'Other current assets': 'amber' };
const sides = computed(() => {
    const found = isOneBook.value ? sidesOf(rows.value) : null;

    return found && [
        { key: 'owned', name: inLocale(found.owned, 'line'), total: found.owned.amount, items: found.parts.map((row) => partOf(row, HELD[row.line] ?? 'graphite')) },
        { key: 'owed', name: inLocale(found.all, 'line'), total: found.all.amount, items: [partOf(found.owed, 'coral'), partOf(found.own, 'violet')] },
    ];
});
/** How many places the server wrote the amounts of the statement with. */
const moneyPlaces = computed(() => decimalsOf(rows.value.find((row) => row.amount != null)?.amount));
/** A statement of the cash goes from what there was to what there is, by what each heading came to. */
const passage = computed(() => {
    const found = isOneBook.value ? passageOf(rows.value) : null;

    return found && [found.start, ...found.moves, found.end].map((row, n, all) => ({ key: row.id, name: inLocale(row, 'line'), short: n === 0 ? t('records.cashStart') : n === all.length - 1 ? t('records.cashEnd') : isLack(row) ? t('records.cashLoose') : null, value: n === 0 || n === all.length - 1 ? row.amount : String(row.amount).replace('-', ''), sign: n === 0 || n === all.length - 1 ? 0 : (Number(row.amount) < 0 ? -1 : 1) }));
});
/*
 * What customers owe by its age, over the list of what is open: the finance page is asked for it over the same days, and says which it is. The
 * report's own words say where the two may differ.
 */
const isAgeing = computed(() => chosen.value === 'receivables_ageing' && isRecords.value);
const owed = useResource((signal) => analytics.finance(filters.analyticsQuery, signal));
watch([isAgeing, () => answer.data.value], () => { if (isAgeing.value && auth.can('finance.view_receivables')) owed.load(); });
const ageing = computed(() => (isAgeing.value ? owed.data.value?.data?.working_capital?.receivables_ageing ?? null : null));
/** What stands over the drawing of a report: what it is of, and in which currency. */
const drawnAs = computed(() => {
    if (sides.value) return t('records.ownedOwed', { currency: inMoney.value });
    if (passage.value) return t('records.cashWent', { currency: inMoney.value });
    if (answers.value.length) return t('records.answers', { currency: answers.value[0].currency });
    if (ageing.value) return t('records.agesAsFinance', { currency: ageing.value.total?.currency ?? '' });

    return most.value ? t('records.largest', { currency: most.value.currency }) : null;
});
const columnName = (id) => inLocale(columns.value.find((column) => column.id === id), 'label');

/*
 * The largest of what a register of records lists, asked of the same report by the order it already takes. Drawn only where the report has one
 * column of money and the five stand in one currency.
 */
const moneyColumn = computed(() => { const all = columns.value.filter(({ type }) => type === 'money'); return shape.value === RECORDS && all.length === 1 && all[0].sort ? all[0] : null; });
const largest = useResource((signal) => reportsApi.run(chosen.value, { ...options(), page: 1, per_page: 5, sort: moneyColumn.value.sort, direction: 'desc' }, signal));
const most = computed(() => {
    const top = isRecords.value && moneyColumn.value && largest.data.value?.meta?.report === chosen.value ? largest.data.value?.data?.rows ?? [] : [];
    const [first, second] = columns.value.filter(({ type, id }) => type === 'text' && !['currency', 'company'].includes(id));
    if (top.length < 3 || !first || new Set(top.map((row) => currencyOf(row, moneyColumn.value))).size !== 1) return null;

    return { currency: currencyOf(top[0], moneyColumn.value), items: top.map((row, n) => ({ key: `${n}`, name: [second, first].filter(Boolean).map(({ id }) => row[id]).filter(Boolean).join(' '), value: row[moneyColumn.value.id], to: documentOf(row) })) };
});
watch([moneyColumn, () => answer.data.value], () => { if (moneyColumn.value && isRecords.value && answerable.value) largest.load(); });
/** A shortened amount has one place, as in the heads of the registers. */
const SHORT = 1;
const short = (value) => (value === null || value === undefined ? '–' : formatDecimal(String(value), { compact: true, decimals: SHORT, locale: locale.value }));
/** In a small window the list of reports stands behind one press that names the report being read. */
const isChoosing = ref(false);
watch(chosen, () => { isChoosing.value = false; });
/** The chosen one is in view in the list as well, without moving the page. */
const rail = ref(null);
watch([chosen, categories], async () => {
    await nextTick();
    const list = rail.value?.$el;
    const one = list?.querySelector('[aria-current]');
    if (one && (one.offsetTop < list.scrollTop || one.offsetTop > list.scrollTop + list.clientHeight - 60)) list.scrollTop = one.offsetTop - list.clientHeight / 2;
});
/** Whose name a column holds, by the hue of whoever it is. */
const WHO = { customer: 'orchid', supplier: 'amber', partner: 'orchid', product: 'amber' };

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
        { value: '', label: formatFacts((report.value?.dimensions ?? []).map((id) => t(`dimension.${id}`)), locale.value) },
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
        // Bars belong on a time axis too: a column per period is how a split answer is read,
        // because one stack per period shows a mix that a run of lines cannot.
        options.push({ value: 'bar', label: t('explorer.view.bar') });
    } else {
        options.push({ value: 'bar', label: t('explorer.view.bar') });
        options.push({ value: 'donut', label: t('explorer.view.donut') });
    }

    return options.some((option) => option.value === declared)
        ? options
        : [...options, { value: declared, label: t(`explorer.view.${declared}`, {}, declared) }];
});

const savedList = computed(() => savedSetups.data.value?.data ?? []);
const scheduleList = computed(() => schedules.data.value?.data ?? []);
const canSchedule = computed(() => !auth.closedPartOf('reports', 'schedules'));
/** Some reports are read here and not taken away, and the server says by which permission. */
const mayTake = computed(() => canSchedule.value && !report.value?.file_needs);

/** What a schedule says about itself in one line: when it runs, and in what. */
function cadenceText(row) {
    const at = `${String(row.hour).padStart(2, '0')}:00`;

    if (row.cadence === 'daily') return t('reports.cadenceDaily', { at });
    if (row.cadence === 'weekly') {
        return t('reports.cadenceWeekly', { day: t(`weekday.${row.weekday ?? 0}`), at });
    }

    const key = { quarterly: 'cadenceQuarterly', annual: 'cadenceAnnual' }[row.cadence] ?? 'cadenceMonthly';

    return t(`reports.${key}`, { day: row.day_of_month ?? 1, at });
}

/** The report a stored definition names, in the reader's language. */
function reportNameOf(definition) {
    if (isOfAView(definition)) return inLocale({ title: definition.title?.en, title_ar: definition.title?.ar }, 'title') ?? '';

    const entry = everyReport.value.find((candidate) => candidate.id === definition?.report);

    return entry ? label(entry) : (definition?.report ?? '');
}

const deliveryTone = { delivered: 'positive', skipped: 'warning', failed: 'danger', running: 'info' };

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
    if (chosen.value === entry.id && !openedSaved.value) return;

    openedSaved.value = null;
    chosen.value = entry.id;
    page.value = 1;
    // A statement is read whole. Its headings and the totals under them belong on one page.
    if (shapeOf(entry.columns ?? []) === STATEMENT) perPage.value = Math.max(perPage.value, 100);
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
    router.replace({ name: 'reports', query: { ...route.query, report: entry.id, saved: undefined } });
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

/*
 * The setup on screen, as the server stores one: the report, how it is cut, its sort, its
 * page size, how it is drawn and its period. Not the page number — a page is where the
 * reader got to, not what they asked — and not the answer.
 */
function definitionFor() {
    return definitionFrom({
        report: chosen.value,
        grouping: grouping.value,
        grain: grain.value,
        metaGrain: meta.value?.grain,
        respondsToTax: Boolean(report.value?.responds_to_tax),
        tax: filters.tax,
        sort: sort.value,
        direction: direction.value,
        perPage: perPage.value,
        visualisation: view.value,
        range: filters.range,
        start: filters.start,
        end: filters.end,
    });
}

/** Put a stored setup back on the page — including its period, so the pill above agrees. */
function applyDefinition(definition) {
    const entry = everyReport.value.find((candidate) => candidate.id === definition.report);
    if (!entry) return false;

    const state = stateFrom(definition, entry);

    chosen.value = state.report;
    page.value = 1;
    grouping.value = state.grouping;
    grain.value = state.grain;
    sort.value = state.sort;
    direction.value = state.direction;
    perPage.value = state.perPage;
    view.value = state.visualisation;

    if (state.tax) filters.setTax(state.tax);

    if (state.range === 'custom' && state.start && state.end) {
        filters.setCustomRange(state.start, state.end);
    } else if (state.range) {
        filters.setRange(state.range);
    }

    return true;
}

async function openSaved(entry) {
    if (!applyDefinition(entry.definition ?? {})) {
        ui.toast(t('reports.savedGone'), 'danger');

        return;
    }

    openedSaved.value = entry.id;
    answer.data.value = null;
    router.replace({ name: 'reports', query: { ...route.query, report: chosen.value, saved: entry.id } });
    await run();
}

async function save() {
    if (!chosen.value || !saveName.value.trim()) return;
    saving.value = true;

    try {
        await savedApi.create({
            ...definitionFor(),
            name: saveName.value.trim(),
            description: saveDescription.value.trim() || null,
            shared: saveShared.value,
        });
        ui.toast(t('reports.savedOk'), 'success');
        saveOpen.value = false;
        saveName.value = '';
        saveDescription.value = '';
        saveShared.value = false;
        savedSetups.load();
    } catch (cause) {
        ui.toast(cause?.message ?? t('reports.saveFailed'), 'danger');
    } finally {
        saving.value = false;
    }
}

async function removeSaved(entry) {
    try {
        await savedApi.remove(entry.id);
        if (openedSaved.value === entry.id) openedSaved.value = null;
        ui.toast(t('reports.savedRemoved'), 'success');
        savedSetups.load();
    } catch (cause) {
        ui.toast(cause?.message ?? t('reports.saveFailed'), 'danger');
    }
}

/*
 * A standing delivery, opened either empty for the report on screen or filled from one that
 * already exists. Editing one re-sends its whole definition, so what arrives next month is
 * what the dialog showed and not a half-updated row.
 */
function openSchedule(row = null) {
    schedulingId.value = row?.id ?? null;
    // A delivered file is read rather than re-opened in a spreadsheet, and only the PDF carries the period,
    // the currency and the methodology on the page with the figures.
    planOfAView.value = isOfAView(row?.definition) ? row.definition : null;
    plan.value = planFrom(row, { name: chosen.value ? label(report.value) : '', formats: meta.value?.formats });

    if (planOfAView.value === null && row) applyDefinition(row.definition ?? {});

    scheduleOpen.value = true;
}

async function saveSchedule() {
    if ((!chosen.value && planOfAView.value === null) || !plan.value.name.trim()) return;
    scheduling.value = true;

    const payload = {
        ...(planOfAView.value ?? definitionFor()),
        ...planned(plan.value),
        enabled: true,
    };

    // The saved setup it came from, recorded for the list to show. The schedule delivers its
    // own stored definition regardless, so this cannot change what arrives.
    if (openedSaved.value && planOfAView.value === null) payload.saved_report_id = openedSaved.value;

    try {
        if (schedulingId.value) {
            await schedulesApi.update(schedulingId.value, payload);
        } else {
            await schedulesApi.create(payload);
        }
        ui.toast(t('reports.scheduleSaved'), 'success');
        scheduleOpen.value = false;
        schedules.load();
    } catch (cause) {
        ui.toast(cause?.message ?? t('reports.scheduleFailed'), 'danger');
    } finally {
        scheduling.value = false;
    }
}

async function toggleSchedule(row) {
    try {
        await schedulesApi.update(row.id, {
            ...(row.definition ?? {}),
            name: row.name,
            format: row.format,
            cadence: row.cadence,
            hour: row.hour,
            weekday: row.weekday,
            day_of_month: row.day_of_month,
            enabled: !row.enabled,
        });
        schedules.load();
    } catch (cause) {
        ui.toast(cause?.message ?? t('reports.scheduleFailed'), 'danger');
    }
}

async function removeSchedule(row) {
    try {
        await schedulesApi.remove(row.id);
        ui.toast(t('reports.scheduleRemoved'), 'success');
        schedules.load();
    } catch (cause) {
        ui.toast(cause?.message ?? t('reports.scheduleFailed'), 'danger');
    }
}

/*
 * The options the file is built from are the options on the screen.
 *
 * This used to send the range and the currency and nothing else, so an owner who set the tax
 * switch to including tax and grouped by salesperson exported a file of net revenue grouped
 * by customer — the report's own defaults — with nothing on the file marking the
 * substitution. `options()` is the same object `run()` sends, minus the pagination: a file
 * covers the whole answer, not the page of it that happens to be on screen.
 */
function exportOptions() {
    const { page: _page, per_page: _perPage, ...rest } = options();
    return rest;
}

async function exportAs(format) {
    exporting.value = format;

    try {
        await exportsApi.create({
            ...exportOptions(),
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
    const listed = catalogue.load();
    const setups = savedSetups.load();

    if (canSchedule.value) schedules.load();

    await listed;

    // A link can name a saved setup, which carries its own period and groupings; otherwise
    // it names a plain report, run over whatever period the reader is already on.
    if (route.query.saved) {
        await setups;

        const setup = savedList.value.find((candidate) => String(candidate.id) === String(route.query.saved));

        following.value = false;

        if (setup) {
            await openSaved(setup);

            return;
        }
    }

    const wanted = route.query.report ? String(route.query.report) : null;
    const entry = everyReport.value.find((candidate) => candidate.id === wanted);

    following.value = false;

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
            <button v-if="chosen" type="button" class="picker" :aria-expanded="isChoosing" aria-controls="report-list" @click="isChoosing = !isChoosing">
                <span class="picker__said"><small>{{ t('records.reports') }}</small><strong>{{ label(report) }}</strong></span><UiIcon name="down" :size="20" />
            </button>
            <FadedEnds id="report-list" ref="rail" as="nav" class="rail" :class="{ 'rail--shut': chosen && !isChoosing }" :aria-label="t('reports.catalogue')">
                <!--
                  Saved setups sit at the top of the same list as the reports, because from
                  where the reader stands that is what they are: a report, already set up.
                -->
                <section v-if="savedList.length" class="rail__group">
                    <h2 class="t-overline rail__heading">{{ t('reports.savedTitle') }}</h2>
                    <ul class="rail__list">
                        <li v-for="entry in savedList" :key="`saved-${entry.id}`" class="rail__saved">
                            <button
                                type="button"
                                class="rail__item"
                                :class="{ 'rail__item--on': entry.id === openedSaved }"
                                :aria-current="entry.id === openedSaved ? 'true' : undefined"
                                @click="openSaved(entry)"
                            >
                                <span class="rail__name">
                                    <bdi>{{ entry.name }}</bdi>
                                    <small class="rail__sub">
                                        {{ formatFacts([reportNameOf(entry.definition), entry.mine ? null : entry.author], locale) }}
                                    </small>
                                </span>
                            </button>
                            <button
                                v-if="entry.mine"
                                type="button"
                                class="rail__drop"
                                :aria-label="t('reports.savedRemove', { name: entry.name })"
                                @click="removeSaved(entry)"
                            ><UiIcon name="close" :size="14" /></button>
                        </li>
                    </ul>
                </section>

                <section v-for="category in categories" :key="category.id" class="rail__group">
                    <h2 class="t-overline rail__heading">{{ inLocale(category, 'label') }}</h2>
                    <p v-if="inLocale(category, 'note')" class="rail__note">{{ inLocale(category, 'note') }}</p>
                    <ul v-if="category.reports.length" class="rail__list">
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
                    <!-- Those that need another permission stand on the shelf they belong to, with what opens them said once. -->
                    <dl v-for="group in category.closed ?? []" :key="group.needs.en" class="rail__closed">
                        <dt v-for="entry in group.reports" :key="entry.id">
                            {{ inLocale(entry, 'label') }}
                            <span class="rail__flag">{{ t('reports.notOpen') }}</span>
                        </dt>
                        <dd>{{ group.needs[locale] }}</dd>
                    </dl>
                </section>
            </FadedEnds>

            <!-- The report. -->
            <div class="main">
                <StateBlock v-if="following" state="loading" :rows="8" />
                <StateBlock
                    v-else-if="!chosen"
                    state="empty"
                    :title="t('reports.pickTitle')"
                    :body="t('reports.pickBody')"
                    :retryable="false"
                >
                    <span class="ways">
                        <UiButton v-for="entry in waysIn" :key="entry.id" size="sm" variant="secondary" @click="open(entry)">
                            {{ label(entry) }}
                        </UiButton>
                    </span>
                </StateBlock>

                <!--
                  Switching report rebuilds everything under the rail — different filters,
                  different columns, a different chart — so the new one is revealed rather
                  than simply appearing in the old one's place. Keyed on the report, so
                  re-running the same report refreshes its figures without replaying this.
                -->
                <div v-else :key="chosen" class="report reveal">
                    <ReportHead :name="label(report)" :says="inLocale(report, 'description')" :drawn="drawnAs">
                        <template v-if="sides" #drawing><Sides :label="drawnAs" :sides="sides" :say="short" /></template>
                        <template v-else-if="passage" #drawing><Waterfall :label="drawnAs" :steps="passage" :currency="inMoney" :decimals="moneyPlaces" :height="250" :glass="false" /></template>
                        <template v-else-if="ageing" #drawing>
                            <div class="owes">
                                <p class="owes__all"><FigureText :metric="ageing.total" compact :decimals="SHORT" /></p>
                                <PartsBand :label="drawnAs" :items="agesOf(ageing, t)" :say="short" />
                                <template v-if="most"><p class="owes__next">{{ t('records.largest', { currency: most.currency }) }}</p><Lanes :label="t('records.largest', { currency: most.currency })" :items="most.items" :say="short" hue="coral" thin /></template>
                            </div>
                        </template>
                        <template v-else-if="answers.length" #drawing><Against :label="label(report)" :items="answers" :now-name="columnName('amount')" :before-name="answers.some(({ before }) => before !== null) ? columnName('prior') : null" /></template>
                        <template v-else-if="most" #drawing><Lanes :label="t('records.largest', { currency: most.currency })" :items="most.items" :say="short" hue="azure" /></template>
                        <template #acts>
                            <!--
                              Asked about the report that is open, not about the page. A report
                              with no data behind it here is not worth asking about, so the
                              button goes when the availability banner appears.
                            -->
                            <AskButton
                                v-if="meta?.available !== false"
                                kind="report"
                                :id="chosen"
                                :label="label(report)"
                            />
                            <UiButton
                                variant="secondary"
                                size="sm"
                                :disabled="meta?.available === false"
                                @click="saveOpen = true"
                            >
                                {{ t('reports.saveSetup') }}
                            </UiButton>
                            <UiButton
                                v-if="mayTake"
                                variant="secondary"
                                size="sm"
                                :disabled="meta?.available === false"
                                @click="openSchedule()"
                            >
                                {{ t('reports.deliver') }}
                            </UiButton>
                            <!--
                              The export choices travel together, so a narrow card wraps the
                              whole group onto its own line rather than leaving one format
                              stranded below the other three.
                            -->
                            <span v-if="!report?.file_needs" class="export-group">
                                <span class="t-label export-label">{{ t('reports.export') }}</span>
                                <UiButton
                                    v-for="format in (meta?.formats ?? [])"
                                    :key="format"
                                    variant="secondary"
                                    size="sm"
                                    :disabled="!mayTake || meta?.available === false"
                                    :loading="exporting === format"
                                    @click="exportAs(format)"
                                >
                                    {{ format.toUpperCase() }}
                                </UiButton>
                            </span>
                        </template>

                        <FileNeeds :needs="report?.file_needs" />
                        <AlertBanner
                            v-if="meta && meta.available === false"
                            tone="warning"
                            :title="t('reports.unavailableHere')"
                            :body="unavailableReason"
                        />

                        <!--
                            Everything that says how to read this report: what the engine remarked, how it was
                            measured, which breakdown is withheld and what a column means. They were four stacks of
                            paragraphs between the settings and the figures; they are one line now, all of it one press
                            away and all of it to whoever hears the page.
                        -->
                        <NoteLine
                            :notes="[...remarks, methodology, ...withheldDimensions.map((entry) => entry.text), ...columnNotes]"
                            marked
                        />
                    </ReportHead>
                    <FilterBar v-if="groupingOptions.length || grainOptions.length || report?.responds_to_tax || viewOptions.length > 1 || choosesColumns">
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
                        <ColumnsMenu v-if="choosesColumns" :choice="choice" />
                    </FilterBar>

                    <!--
                      A report its sources cannot answer shows the banner above and nothing
                      else: an empty table under it would repeat the same sentence a second
                      time, and a pager over no rows reads as a page that failed to load.
                    -->
                    <!-- A record report: declared columns, server-side sorting over the whole set. -->
                    <UiCard v-if="isRecords && answerable" :padded="false">
                        <StatementTable v-if="shape === STATEMENT && rows.length" :columns="columns" :rows="rows" :caption="label(report)" :document-of="documentOf" />
                        <LedgerTable v-else-if="shape === LEDGER && rows.length" :columns="columns" :rows="rows" :caption="label(report)" :document-of="documentOf" />
                        <DataTable
                            v-else
                            :columns="choice.shown.value"
                            :rows="rows"
                            :adds-up="(row) => row.level === 'total'"
                            :sort="meta?.sort"
                            :direction="meta?.direction"
                            :loading="answer.isLoading.value"
                            :state="answer.state.value"
                            :empty-text="meta?.available === false ? unavailableReason : t('reports.noRows')"
                            @sort="onSort"
                            @retry="run"
                        >
                            <template v-for="column in columns" :key="column.id" #[`cell-${column.id}`]="{ row }">
                                <!-- What a total does not add up is not missing from it. -->
                                <span v-if="row.level === 'total' && row[column.id] == null" />
                                <router-link v-else-if="(column.id === 'document' || column.leads) && documentOf(row)" :to="documentOf(row)" class="opens"><bdi>{{ column.localised ? inLocale(row, column.id) : row[column.id] }}</bdi></router-link>
                                <MoneyText
                                    v-else-if="column.type === 'money'"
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
                                <bdi v-else-if="column.localised">{{ inLocale(row, column.id) ?? row[column.id] ?? '—' }}</bdi>
                                <Party v-else-if="WHO[column.id] && row[column.id]" :name="String(row[column.id])" :hue="WHO[column.id]" :icon="column.id === 'product' ? 'products' : null" />
                                <bdi v-else>{{ row[column.id] ?? '—' }}</bdi>
                            </template>
                        </DataTable>

                        <template v-if="rows.length && (shape !== STATEMENT || meta.total > rows.length)" #footer>
                            <TablePager rows :meta="meta" @page="setPage" @per-page="setPerPage" />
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
                            :state="answer.state.value"
                            :conditions="false"
                            @sort="onSort"
                            @retry="run"
                        />

                        <template #footer>
                            <TablePager rows :meta="meta" @page="setPage" @per-page="setPerPage" />
                        </template>
                    </UiCard>

                    <p v-if="meta?.generated_at" class="t-body-sm stamp">
                        {{ t('reports.generated', { at: formatDate(meta.generated_at, locale) }) }}
                    </p>
                </div>

                <!--
                  Standing deliveries. A list rather than a card each: four schedules as four
                  cards is a screen of scrolling to read four sentences. Each row says when it
                  runs and how the last attempt went — a skipped delivery states its reason,
                  because a report that stopped arriving without explanation reads as broken.
                -->
                <ClosedPart part="schedules" />
                <UiCard v-if="canSchedule && scheduleList.length" :title="t('reports.deliveriesTitle')">
                    <ul class="deliveries">
                        <li v-for="row in scheduleList" :key="row.id" class="delivery">
                            <div class="delivery__what">
                                <p class="delivery__name"><bdi>{{ row.name }}</bdi></p>
                                <p class="t-body-sm delivery__meta facts-line">
                                    <span>{{ reportNameOf(row.definition) }}</span>
                                    <span>{{ row.format.toUpperCase() }}</span>
                                    <span>{{ cadenceText(row) }}</span>
                                </p>
                                <p v-if="row.last_status" class="t-body-sm delivery__last">
                                    <StatusChip
                                        :tone="deliveryTone[row.last_status] ?? 'neutral'"
                                        :label="t(`reports.delivery.${row.last_status}`, {}, row.last_status)"
                                    />
                                    <span v-if="row.last_run_at">{{ formatDate(row.last_run_at, locale) }}</span>
                                    <span v-if="row.last_late_since">{{ t('reports.deliveryLate', { date: formatDate(row.last_late_since, locale) }) }}</span>
                                    <span v-if="row.last_reason" class="delivery__reason"><bdi>{{ inLocale(row, 'last_reason') ?? row.last_reason }}</bdi></span>
                                </p>
                                <p v-else class="t-body-sm delivery__last">{{ t('reports.deliveryPending') }}</p>
                            </div>
                            <div class="delivery__do">
                                <UiButton variant="ghost" size="sm" @click="toggleSchedule(row)">
                                    {{ row.enabled ? t('reports.pause') : t('reports.resume') }}
                                </UiButton>
                                <UiButton variant="ghost" size="sm" @click="openSchedule(row)">{{ t('app.edit') }}</UiButton>
                                <UiButton variant="ghost" size="sm" @click="removeSchedule(row)">{{ t('app.delete') }}</UiButton>
                            </div>
                        </li>
                    </ul>
                </UiCard>
            </div>
        </div>

        <!-- Keeping a setup. -->
        <UiModal :open="saveOpen" :title="t('reports.saveTitle')" @close="saveOpen = false">
            <p class="t-body-sm dialog-note">{{ t('reports.saveNote') }}</p>
            <div class="dialog-stack">
                <UiField :label="t('reports.saveName')">
                    <UiInput v-model="saveName" maxlength="120" />
                </UiField>
                <UiField :label="t('reports.saveDescription')">
                    <UiInput v-model="saveDescription" maxlength="500" />
                </UiField>
            </div>
            <label class="share">
                <input v-model="saveShared" type="checkbox" />
                <span>
                    {{ t('reports.shareIt') }}
                    <small>{{ t('reports.shareNote') }}</small>
                </span>
            </label>

            <template #footer>
                <UiButton variant="ghost" @click="saveOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="saving" :disabled="!saveName.trim()" @click="save">
                    {{ t('app.save') }}
                </UiButton>
            </template>
        </UiModal>

        <!-- Asking for it to arrive. -->
        <UiModal :open="scheduleOpen" :title="t('reports.scheduleTitle')" @close="scheduleOpen = false">
            <p class="t-body-sm dialog-note">{{ t('reports.scheduleNote', { report: planOfAView ? reportNameOf(planOfAView) : label(report) }) }}</p>
            <ScheduleFields v-model="plan" :formats="meta?.formats ?? ['pdf', 'xlsx', 'csv']" />

            <template #footer>
                <UiButton variant="ghost" @click="scheduleOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton
                    variant="primary"
                    :loading="scheduling"
                    :disabled="!plan.name.trim() || (!chosen && planOfAView === null)"
                    @click="saveSchedule"
                >
                    {{ t('app.save') }}
                </UiButton>
            </template>
        </UiModal>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
/* What is noted here is read whole. */
:deep(.note__lines) { white-space: normal; }
.ways { display: flex; flex-wrap: wrap; justify-content: center; gap: var(--space-3); }

.layout {
    display: grid;
    gap: var(--frame-gap);
    grid-template-columns: minmax(0, 1fr);
    align-items: start;
}
@media (min-width: 1040px) {
    .layout { grid-template-columns: 248px minmax(0, 1fr); }
    .layout > .rail { position: sticky; top: 12px; }
}

/*
 * The catalogue is a list with a rule down one side, not a column of cards. Twenty reports as
 * twenty cards is five screens of scrolling to find the one you wanted.
 */
.rail {
    border-radius: var(--corner-tile);
    background: var(--tile);
    box-shadow: var(--sheet-shade);
    position: relative;
    padding: var(--space-3);
    max-height: calc(100vh - 32px);
}
/*
 * Narrower than two columns, the catalogue sits above the report rather than beside it, and a
 * full-height list means that choosing a report leaves you looking at the list. Once a report is
 * chosen the list stands behind a press that names it, and pressed it opens in its place.
 */
@media (max-width: 1039px) {
    .rail { max-height: 60vh; }
    .rail--shut { display: none; }
}
.picker { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-block-size: 56px; padding: var(--space-2) var(--space-5); border: 0; border-radius: var(--corner-tile); background: var(--tile); color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.picker__said { display: grid; line-height: var(--leading-head); }
.picker small { font-size: var(--type-0); color: var(--text-2); }
.picker strong { font-size: var(--type-3); font-weight: var(--weight-name); }
.picker > :last-child { flex: none; transition: rotate var(--time-quick) var(--spring); }
.picker[aria-expanded='true'] > :last-child { rotate: 180deg; }
@media (min-width: 1040px) { .picker { display: none; } }
.owes { display: grid; gap: var(--space-3); }
.owes__all { margin: 0; font-size: var(--figure-great); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.owes__all :deep(.fig__code) { font-size: var(--type-2); }
.owes__next { margin: var(--space-3) 0 0; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.rail__group + .rail__group { margin-top: var(--space-1); border-top: 1px solid var(--line); padding-top: var(--space-1); }
.rail__heading {
    color: var(--text-muted);
    padding: var(--space-2) var(--space-3) var(--space-1);
    margin: 0;
}
.rail__note { margin: 0; padding: 0 var(--space-3) var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.rail__list { list-style: none; margin: 0; padding: 0; }
.rail__item {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-2);
    width: 100%;
    padding: var(--space-2) var(--space-3);
    border: 0;
    border-radius: var(--corner-small);
    background: transparent;
    color: var(--text);
    font: inherit;
    text-align: start;
    cursor: pointer;
}
.rail__item:hover { background: var(--surface-sunken); }
.rail__item:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; }
.rail__item--on, .rail__item--on:hover { background: var(--bone); color: var(--on-bone); font-weight: var(--weight-name); }
.rail__item--off:not(.rail__item--on) .rail__name { color: var(--text-muted); }
.rail__closed { margin: 0; padding: 0 var(--space-3); }
.rail__closed dt { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-2); padding: var(--space-2) 0; color: var(--text-muted); }
.rail__closed dd { margin: 0 0 var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.rail__flag {
    flex: none;
    font-size: var(--type-0);
    color: var(--text-muted);
    white-space: nowrap;
}
/* On the ground of the chosen one the quieter ink is too faint. */
.rail__item--on .rail__flag { color: inherit; }

.main { display: grid; gap: var(--frame-gap); min-width: 0; }
/* The chosen report's own stack, so wrapping it for the reveal changes no geometry. */
.report { display: grid; gap: var(--frame-gap); min-width: 0; }

.note {
    color: var(--text-muted);
    margin: var(--space-2) 0 0;
    max-width: 92ch;
}
.stamp { color: var(--text-muted); margin: 0; }
.opens { color: var(--brand-ink); text-decoration-line: underline; }
.opens:hover { text-decoration: underline; }
.report :deep(.pager) { padding: var(--space-3) 0 0; }
.export-group { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.export-label { color: var(--text-muted); align-self: center; margin-inline-end: var(--space-1); }

/* A saved setup carries its report's name under its own, so two setups of the same report
 * are told apart by what the reader called them rather than by opening both. */
.rail__saved { display: flex; align-items: stretch; }
.rail__saved .rail__item { flex: 1; min-width: 0; }
.rail__name { display: grid; min-width: 0; }
.rail__sub {
    color: var(--text-muted);
    font-size: var(--type-0);
    font-weight: 400;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.rail__drop {
    flex: none;
    border: 0;
    background: transparent;
    color: var(--text-muted);
    font-size: var(--type-3);
    line-height: var(--leading-tight);
    padding: 0 var(--space-2);
    border-radius: var(--radius-sm);
    cursor: pointer;
}
.rail__drop:hover { color: var(--danger-text); background: var(--surface-sunken); }
.rail__drop:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; }

.deliveries { list-style: none; margin: 0; padding: 0; }
.delivery {
    display: flex;
    flex-wrap: wrap;
    align-items: start;
    justify-content: space-between;
    gap: var(--space-2);
    padding: var(--space-3) 0;
    border-bottom: 1px solid var(--border);
}
.delivery:first-child { padding-top: 0; }
.delivery:last-child { border-bottom: 0; padding-bottom: 0; }
.delivery__what { min-width: 0; }
.delivery__name { margin: 0; font-weight: 500; }
.delivery__meta { color: var(--text-muted); margin: var(--space-1) 0 0; }
.delivery__last {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
    color: var(--text-muted);
    margin: var(--space-2) 0 0;
}
.delivery__reason { max-width: 60ch; }
.delivery__do { display: flex; flex-wrap: wrap; gap: var(--space-1); }

.dialog-note { color: var(--text-muted); margin: 0 0 var(--space-3); }
.dialog-stack { display: grid; gap: var(--space-3); }

/* Sharing is a sentence, not a toggle with a label: what it shares, and what it does not. */
.share {
    display: flex;
    gap: var(--space-2);
    align-items: start;
    margin-top: var(--space-3);
    cursor: pointer;
}
.share span { display: grid; gap: var(--space-1); }
.share small { color: var(--text-muted); }
</style>
