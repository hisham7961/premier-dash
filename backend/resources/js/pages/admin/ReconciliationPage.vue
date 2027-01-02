<script setup>
/*
 * Source reconciliation: how many figures disagree with Odoo, and in which measure.
 *
 * The count of comparisons that disagree leads, over a field of every measure by its periods, where one that differs is seen before it is
 * read. The measure that is pressed says its largest difference beside the field, both sides of it, and has its periods under it. Whose books
 * and which days were compared stand with the act that compares them again; the account is chosen in the bar.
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
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import BarField from '../../components/frame/BarField.vue';
import MeasureField from '../../components/access/MeasureField.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import AskOnce from '../../components/legal/AskOnce.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import MoneyText from '../../components/MoneyText.vue';
import ProgressBar from '../../components/ProgressBar.vue';
import Gripping from '../../components/layout/Gripping.vue';
import TwoBooks from '../../components/access/TwoBooks.vue';
import Sheet from '../../components/layout/Sheet.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import { parseConnectionId } from '../../components/odoo/connections.js';
import { reconciliation } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../lib/format.js';
import { asWritten, saidIn } from '../../lib/bilingual.js';
import { saveResponse } from '../../lib/download.js';

const { t, tn, locale } = useI18n();
const { asked: question, ask, answer } = useAsk();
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

const number = (value) => formatNumber(value ?? 0, { locale: locale.value });
const canRun = computed(() => auth.can('admin.run_sync'));
const starting = ref(false);

/* The engine's own vocabulary, worst first, each with a colour and a word of its own. */
const STATUSES = ['differs', 'agrees', 'source_unavailable', 'access_restricted', 'unverifiable', 'not_attempted'];
/** What the comparisons came to besides differing, each by its own word: what did not answer is not agreement. */
const outcomes = computed(() => STATUSES.filter((key) => key !== 'differs' && Number(summary.value[key] ?? 0) > 0)
    .map((key) => `${t(`reconciliation.status.${key}`)}: ${number(summary.value[key])}`).join(locale.value === 'ar' ? '، ' : ', '));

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
const columns = computed(() => [
    { key: 'period', label: t('reconciliation.column.period'), primary: true, prose: true },
    { key: 'odoo_value', label: t('reconciliation.column.odoo'), align: 'end', numeric: true },
    { key: 'mirror_value', label: t('reconciliation.column.mirror'), align: 'end', numeric: true },
    { key: 'difference', label: t('reconciliation.column.difference'), align: 'end', numeric: true },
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

const openMeasure = ref(null);
/** The measure that is read: the one that was pressed, or the first, which is the one furthest apart where any differs. */
const openId = computed({ get: () => reading.value?.id ?? null, set: (id) => { openMeasure.value = id; } });
const reading = computed(() => byMeasure.value.find(({ id }) => id === openMeasure.value) ?? byMeasure.value[0] ?? null);
const POINT = { agrees: 'agrees', differs: 'differs' };
/** Each measure as a row of the field: its periods in their order, and what it came to for whoever does not see the points. */
const fieldRows = computed(() => byMeasure.value.map((group) => ({
    key: group.id,
    group,
    name: measureName(group.measure),
    under: several.value ? group.company_name : null,
    says: [tn('reconciliation.agreeIn', group.agrees), ...outcomeOf(group)].filter(Boolean).join('. '),
    periods: [...group.rows].sort((a, b) => String(a.period_start).localeCompare(String(b.period_start)))
        .map((row, i) => ({ key: `${row.period_start}-${i}`, name: `${formatDate(row.period_start, locale.value)}: ${t(`reconciliation.status.${row.status}`, {}, row.status)}`, state: POINT[row.status] ?? 'unknown' })),
})));
const periodsOf = (group) => [...group.rows].sort((a, b) => (b.status === 'differs') - (a.status === 'differs') || String(b.period_start).localeCompare(String(a.period_start))).map((row, index) => ({ ...row, id: `${row.measure}-${row.company_id}-${row.period_start}-${index}` }));
/** What a measure came to, in words: that its periods agree is the usual state, and is said quietly. */
const outcomeOf = (group) => [
    group.differs ? tn('reconciliation.differIn', group.differs) : null,
    group.unverified ? tn('reconciliation.notCompared', group.unverified) : null,
];

const about = computed(() => [
    { key: 'of', label: t('reconciliation.column.company'), value: shown.value.length ? formatList(shown.value.map((company) => asWritten(company.name)), locale.value) : null },
    { key: 'days', label: t('reconciliation.window'), value: `${formatDate(run.value.from, locale.value)} – ${formatDate(run.value.to, locale.value)}` },
    { key: 'state', label: t('reconciliation.column.status'), value: t(`reconciliation.state.${run.value.state}`, {}, run.value.state), note: run.value.finished_at ? formatDateTime(run.value.finished_at, locale.value) : null, sentence: true },
    { key: 'demo', label: t('admin.odoo.accounts'), value: [account.value?.is_demo ? t('admin.odoo.providerMock') : null, account.value?.is_active === false ? t('admin.odoo.accountDisabled') : null].filter(Boolean).join('. '), sentence: true },
    { key: 'reads', label: t('reconciliation.sourceReads'), value: number(run.value.source_reads), note: `${t('reconciliation.passes')}: ${number(run.value.passes)}` },
]);
const notes = computed(() => [
    (locale.value === 'ar' ? meta.value?.note_ar : meta.value?.note) ?? meta.value?.note,
    (locale.value === 'ar' ? run.value?.note_ar : run.value?.note) ?? run.value?.note,
]);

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

/** The account that is compared: as the answer names it, and while there is none as this page asks for it. The server takes its own where nobody named one. */
const compared = computed(() => account.value ?? auth.companies.map(({ odoo_connection: one }) => one).find((one) => one?.id != null && one.id === accountId.value) ?? null);

async function start() {
    const name = asWritten(compared.value?.name ?? '');
    if (!await ask({
        title: name ? `${t('reconciliation.run')}: ${name}` : t('reconciliation.run'),
        body: name ? t('reconciliation.runConfirm', { name }) : t('reconciliation.runSays'),
        action: t('reconciliation.run'),
    })) return;

    starting.value = true;
    refusal.value = null;
    try {
        await reconciliation.run({ connection_id: compared.value?.id ?? accountId.value ?? undefined });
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
        <PageHeader :title="t('reconciliation.title')" :purpose="t('reconciliation.subtitle')" />
        <BarField v-if="accountOptions.length > 1" :label="t('admin.sync.account')" for-id="compared-account">
            <UiSelect id="compared-account" :model-value="String(account?.id ?? '')" :options="accountOptions" :disabled="starting" @update:model-value="chooseAccount" />
        </BarField>
        <BarField v-if="companyOptions.length" :label="t('reconciliation.column.company')" for-id="compared-company">
            <UiSelect id="compared-company" :model-value="String(shown[0]?.id ?? '')" :options="companyOptions" @update:model-value="chooseCompany" />
        </BarField>

        <PageComing v-if="['idle', 'loading'].includes(latest.state.value)" state="loading" :wide="8" :rows="[260, 200]" />
        <template v-else-if="latest.state.value !== 'ready'">
            <Tile v-if="refusal" rank="signal" :title="t('reconciliation.notStarted')" :wide="12"><p class="tells" role="alert">{{ refusal }}</p></Tile>
            <!-- What was compared does not come, and a comparison can be asked for all the same. -->
            <StateBlock :state="latest.state.value" page @retry="latest.load()">
                <UiButton v-if="canRun && ['error', 'offline'].includes(latest.state.value)" :loading="starting" @click="start">{{ t('reconciliation.run') }}</UiButton>
            </StateBlock>
        </template>

        <template v-else>
            <Tile v-if="refusal" rank="signal" :title="t('reconciliation.notStarted')" :wide="12"><p class="tells" role="alert">{{ refusal }}</p></Tile>

            <!-- Nothing has been compared. Said in words, with the distinction spelled out, because the alternative reading is the dangerous one. -->
            <Gripping v-if="!run" form="step" :wide="9" :rows="[360]" fills>
                <template #lead="{ grips }">
                    <Tile rank="lead" :title="account?.name ?? t('reconciliation.title')" :wide="12" :grips="grips">
                        <div class="sides">
                            <div>
                                <p class="never">{{ t('reconciliation.neverTitle') }}</p>
                                <p class="tells">{{ (locale === 'ar' ? meta?.note_ar : meta?.note) ?? meta?.note }}</p>
                            </div>
                            <TwoBooks state="never" :one="t('reconciliation.column.odoo')" :other="t('reconciliation.column.mirror')" />
                        </div>
                    </Tile>
                </template>
                <template #beside="{ grips }">
                    <Tile :hue="canRun ? 'lime' : 'graphite'" :title="t('reconciliation.first')" :wide="12" :grips="grips">
                        <p class="tells tells--name">{{ t('reconciliation.subtitle') }}</p>
                        <p class="tells">{{ t(canRun ? 'reconciliation.runSays' : 'reconciliation.needsPermission') }}</p>
                        <UiButton v-if="canRun" class="at-foot" variant="primary" :loading="starting" @click="start">{{ t('reconciliation.run') }}</UiButton>
                    </Tile>
                </template>
            </Gripping>

            <Gripping v-else form="step" :wide="8" :rows="[260, 200]">
                <template #lead="{ grips }">
                    <Tile rank="lead" :title="t('reconciliation.headline')" :period="account?.name" :wide="12" :grips="grips">
                        <p class="lead"><bdi>{{ number(summary.differs) }}</bdi><span class="lead__of">{{ t('reconciliation.ofComparisons', { n: number(rows.length) }) }}</span></p>
                        <template v-if="run.state === 'running'">
                            <ProgressBar class="bar" :percent="donePercent" :label="t('reconciliation.progressLabel')" :height="6" />
                            <p class="tells" role="status">{{ t('reconciliation.progress', { done: number(run.units_done), total: number(run.units_total) }) }}</p>
                        </template>
                        <!-- One line per measure and company, which is the shape of the question. -->
                        <MeasureField v-if="rows.length" v-model="openId" class="measures" :rows="fieldRows" :label="t('reconciliation.measures')" :from="formatDate(run.from, locale)" :to="formatDate(run.to, locale)" :end="t('reconciliation.column.worst')">
                            <template #end="{ row: { group } }">
                                <template v-if="group.worst">
                                    <span v-if="group.withheld" class="quiet">{{ t('legal.shared.withheld') }}</span>
                                    <MoneyText v-else-if="measureUnit(group.measure) === 'money'" :value="group.worst.difference" :currency="group.worst.currency" :decimals="group.worst.currency_decimals" signed />
                                    <span v-else dir="ltr">{{ quantity(group.worst.difference) }}</span>
                                </template>
                            </template>
                        </MeasureField>
                        <p v-if="outcomes" class="tells outcomes">{{ outcomes }}</p>
                    </Tile>
                </template>
                <template #beside="{ grips }">
                    <!-- The measure that is pressed: the period in which the two sides are furthest apart, with what each of them said. -->
                    <Tile v-if="reading?.worst" hue="coral" :title="measureName(reading.measure)" :period="several ? reading.company_name : null" :wide="12" :grips="grips">
                        <p v-if="reading.withheld" class="tells">{{ t('reconciliation.withheld', { why: saidIn(reading.withheld, locale) }) }}</p>
                        <template v-else>
                            <p class="apart"><MoneyText v-if="measureUnit(reading.measure) === 'money'" :value="reading.worst.difference" :currency="reading.worst.currency" :decimals="reading.worst.currency_decimals" signed /><span v-else dir="ltr">{{ quantity(reading.worst.difference) }}</span></p>
                            <p class="tells">{{ formatDate(reading.worst.period_start, locale) }}</p>
                            <dl class="both-sides">
                                <div v-for="side in ['odoo', 'mirror']" :key="side"><dt>{{ t(`reconciliation.column.${side}`) }}</dt><dd><MoneyText v-if="measureUnit(reading.measure) === 'money'" :value="reading.worst[`${side}_value`]" :currency="reading.worst.currency" :decimals="reading.worst.currency_decimals" /><span v-else dir="ltr">{{ quantity(reading.worst[`${side}_value`]) }}</span></dd></div>
                            </dl>
                        </template>
                    </Tile>
                    <Tile v-else-if="reading" :hue="reading.agrees ? 'teal' : 'graphite'" :title="measureName(reading.measure)" :period="several ? reading.company_name : null" :wide="12" :grips="grips">
                        <p class="never">{{ tn('reconciliation.agreeIn', reading.agrees) }}</p>
                        <p v-if="reading.unverified" class="tells">{{ tn('reconciliation.notCompared', reading.unverified) }}</p>
                        <p v-if="reading.withheld" class="tells">{{ t('reconciliation.withheld', { why: saidIn(reading.withheld, locale) }) }}</p>
                    </Tile>
                    <Tile v-else hue="graphite" :title="t('reconciliation.emptyTitle')" :wide="12" :grips="grips"><p class="tells">{{ emptyBecause }}</p></Tile>
                </template>
                <!-- Whose books: a second account looks exactly like the first without this. -->
                <Tile :title="t('reconciliation.thisRun')" :wide="12">
                    <FactList :facts="about" />
                    <template v-if="!reading"><p v-for="note in notes.filter(Boolean)" :key="note" class="tells">{{ note }}</p></template>
                    <p v-if="!canRun" class="tells quiet">{{ t('reconciliation.needsPermission') }}</p>
                    <div class="acts at-foot">
                        <UiButton v-if="canRun" :loading="starting" @click="start">{{ t('reconciliation.run') }}</UiButton>
                        <UiButton v-if="rows.length" :loading="exporting" @click="exportCsv">{{ t('reconciliation.export') }}</UiButton>
                    </div>
                </Tile>
            </Gripping>

            <Sheet v-if="run && reading" :title="measureName(reading.measure)" :period="several ? reading.company_name : null" :notes="[differing.length ? t('reconciliation.differBody') : null, ...notes]">
                <SheetPart flush>
                    <DataTable :columns="columns" :rows="periodsOf(reading)" row-key="id" :most="Math.max(6, reading.differs)">
                        <!-- Agreement has no word. Whatever else a period came to stands under its day, with the reason in the
                             reader's own language. -->
                        <template #cell-period="{ row }">
                            <span>{{ formatDate(row.period_start, locale) }}</span>
                            <span v-if="row.status !== 'agrees'" class="under" :class="{ 'under--bad': row.status === 'differs' }">{{ t(`reconciliation.status.${row.status}`, {}, row.status) }}</span>
                            <span v-if="said(row)" class="under">{{ said(row) }}</span>
                        </template>
                        <!-- Each side's own figure, at its own currency's precision. A quantity is not money and is not given a
                             currency. Where the two agree the difference is nothing, and has no nought. -->
                        <template v-for="side in ['odoo_value', 'mirror_value', 'difference']" :key="side" #[`cell-${side}`]="{ row }">
                            <span v-if="row.withheld_because" class="quiet">{{ t('legal.shared.withheld') }}</span>
                            <span v-else-if="side === 'difference' && Number(row.difference ?? 1) === 0" class="quiet">0</span>
                            <MoneyText v-else-if="measureUnit(row.measure) === 'money'" :value="row[side]" :currency="row.currency" :decimals="row.currency_decimals" :signed="side === 'difference'" />
                            <span v-else dir="ltr">{{ quantity(row[side]) }}</span>
                        </template>
                    </DataTable>
                </SheetPart>
            </Sheet>
        </template>
        <AskOnce :asked="question" @answer="answer" />
    </PageBody>
</template>

<style scoped>
.sides { display: grid; align-items: center; gap: var(--space-5); }
@media (min-width: 900px) { .sides { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
@media (min-width: 900px) { .gripping--fills .sides { grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); } }
.never { margin: 0 0 var(--space-3); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.at-foot { align-self: start; margin-block-start: auto; }
p:has(+ .at-foot) { margin-block-end: var(--space-3); }
.lead { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); margin: 0 0 var(--space-2); font-size: var(--figure-great); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.lead__of { font-size: var(--type-3); font-weight: 400; }
.tells { margin: 0; max-width: 46rem; line-height: var(--leading-body); }
.tells + .tells { margin-block-start: var(--space-2); }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.bar { margin-block: var(--space-3) var(--space-2); }
.under { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); white-space: normal; }
.under--bad { color: var(--warning-text); }
.outcomes { margin-block-start: var(--space-3); color: var(--text-2); font-size: var(--type-1); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-block-start: var(--space-3); }
.apart { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.both-sides { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; }
.both-sides div { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); }
.both-sides dd { margin: 0; font-weight: var(--weight-name); }
</style>
