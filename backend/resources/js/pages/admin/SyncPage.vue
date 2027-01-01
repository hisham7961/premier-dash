<script setup>
/*
 * Synchronisation health: how much of one Odoo account arrives on time, how old it is, and what keeps the rest.
 *
 * What leads is how many data sets are up to date, and beside it on the signal the one thing that stops the others, with
 * what to do about it. Under them the data sets themselves, the failing ones first, and a data set that is well says only
 * when it was read and how much of it is held. The last run, the errors, the comparison with Odoo and the heavy actions
 * are looked up and not watched, so they are folded, and each stands open where something is wrong in it.
 *
 * A step is "stale" after three times its own interval without a success — the API decides
 * that, not this page, so the mobile app and the dashboard agree on what behind means.
 * Running a sync queues a job; the button does not pretend the work finished.
 *
 * Every figure here belongs to ONE Odoo account. Each connected account is read on its own
 * schedule, through its own credentials, with its own circuit breaker and its own queue
 * lane, so there is no such thing as the platform's synchronisation health — only this
 * account's. The API has always taken a `connection_id` and answered for the first active
 * account when none was named, which meant that with a second account connected this page
 * silently reported on one of them and gave the reader no way to tell which, or to look at
 * the other. The account is now chosen here and carried on every request this page makes,
 * and nothing on it is summed across accounts.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BarField from '../../components/frame/BarField.vue';
import DotCount from '../../components/layout/DotCount.vue';
import FoldedLines from '../../components/layout/FoldedLines.vue';
import FirstFew from '../../components/FirstFew.vue';
import PageBody from '../../components/PageBody.vue';
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import DataTable from '../../components/DataTable.vue';
import AskOnce from '../../components/legal/AskOnce.vue';
import FactList from '../../components/legal/FactList.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import Gripping from '../../components/layout/Gripping.vue';
import DataLoom from '../../components/access/DataLoom.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Tile from '../../components/layout/Tile.vue';
import StateBlock from '../../components/StateBlock.vue';
import AccountHealth from '../../components/odoo/AccountHealth.vue';
import FirstReading from '../../components/odoo/FirstReading.vue';
import InvoiceLines from '../../components/odoo/InvoiceLines.vue';
import { parseConnectionId } from '../../components/odoo/connections.js';
import { admin } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { calledBy } from '../../lib/bilingual.js';
import { inView } from '../../lib/share.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime, formatAge, formatNumber, formatList } from '../../lib/format.js';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();
const { t, tn, locale } = useI18n();
const { asked, ask, answer } = useAsk();
const n = (value) => formatNumber(value, { locale: locale.value });

/*
 * Which account this page is reporting on. `null` means "whichever the server considers the
 * first active one", which is what every request did before and what still happens while the
 * first answer is on its way. The setup of an account and an alert about it send their reader here
 * with that account in the address.
 */
const connectionId = ref(parseConnectionId(route.query.connection));

/* Spread into every request, and empty when no account has been chosen, so a `connection_id`
   of `null` is never sent as a literal. */
const scope = () => (connectionId.value === null ? {} : { connection_id: connectionId.value });

const status = useResource(() => admin.syncStatus(scope()));
const errors = useResource(() => admin.syncErrors({ per_page: 50, ...scope() }));
const completeness = useResource(() => admin.syncCompleteness(scope()));

const payload = computed(() => status.data.value?.data ?? null);
const meta = computed(() => status.data.value?.meta ?? null);

/*
 * The accounts to choose between: the ones this reader administers, as the server names them with
 * the status itself. Whoever may watch the synchronisation may choose here, also without the right
 * to change an account.
 */
const accountOptions = computed(() => (payload.value?.accounts ?? []).map((account) => ({
    value: String(account.id),
    label: account.is_active ? account.name : t('admin.sync.accountOff', { name: account.name }),
})));

/* The step of the setup that keeps a synchronisation of this account from starting, or null. */
const blocking = computed(() => payload.value?.blocking ?? null);
const setupLink = computed(() => ({ path: '/admin/odoo', query: { connection: String(payload.value?.connection?.id ?? '') } }));
const firstReading = computed(() => payload.value?.first_reading ?? null);
/** What fails or lags first, so that nothing that wants somebody waits behind a press. */
const HOW_BAD = { failing: 0, stale: 1, never_synced: 2, never: 2 };
const worstFirst = (rows, badness) => [...rows].sort((a, b) => badness(a) - badness(b));
const steps = computed(() => worstFirst(payload.value?.steps ?? [], ({ state }) => HOW_BAD[state] ?? 3));
const notOffered = computed(() => payload.value?.not_offered ?? []);
const jobs = computed(() => payload.value?.recent_jobs ?? []);
const errorRows = computed(() => errors.data.value?.data ?? []);

/** So many rows of each table are in view, and every one that failed. */
const IN_VIEW = 8;
const many = (rows, wants) => Math.max(IN_VIEW, rows.filter(wants).length);

const running = ref(false);
const failedSteps = computed(() => meta.value?.failed_steps ?? []);
const activeRun = computed(() => payload.value?.active_run ?? null);
const lastRun = computed(() => payload.value?.last_run ?? null);
const history = computed(() => payload.value?.historical_import ?? null);
const HOW_INCOMPLETE = { danger: 0, warning: 1, info: 2, neutral: 3 };
const checks = computed(() => worstFirst(completeness.data.value?.data ?? [], ({ status }) => HOW_INCOMPLETE[CHECK_TONES[status]] ?? 4));
const checksMeta = computed(() => completeness.data.value?.meta ?? null);
const canRun = computed(() => auth.can('admin.run_sync'));

const CHECK_TONES = {
    complete: 'positive', incomplete: 'danger', incremental_only: 'warning', diverged: 'warning',
    in_progress: 'info', failed: 'danger', access_restricted: 'danger', unavailable: 'neutral', unverifiable: 'neutral',
};
/*
 * The heavy actions. Each one is confirmed in words that say what it does, and none of them
 * can be started while another run holds the connection: the server answers 409 and this
 * page says so instead of queueing a second, interleaved run.
 */
const CONTROL_ACTIONS = [
    { key: 'full', confirm: 'fullConfirm', call: () => admin.runSync({ mode: 'initial', confirm: true, ...scope() }) },
    { key: 'backfill', confirm: 'backfillConfirm', call: () => admin.runSync({ mode: 'backfill', confirm: true, ...scope() }) },
    { key: 'reconcile', confirm: 'reconcileConfirm', call: () => admin.runSync({ mode: 'reconcile', confirm: true, ...scope() }) },
    { key: 'discovery', confirm: 'discoveryConfirm', call: () => admin.refreshDiscovery(scope()) },
    { key: 'verify', confirm: 'verifyConfirm', call: () => admin.verifySync(scope()) },
];

async function start(call, said = 'admin.sync.control.queued', words = {}) {
    running.value = true;
    try {
        await call();
        ui.toast(t(said, words), 'success');
        await status.load();
    } catch (cause) {
        ui.toast(cause?.status === 409 ? t('admin.sync.control.busy') : cause.message, 'danger');
        // What stands in the way is said on the page as well, with the step that comes next.
        if (cause?.status === 422) await status.load();
    } finally {
        running.value = false;
    }
}

async function control(action) {
    const name = t(`admin.sync.control.${action.key}`);
    if (await ask({ title: name, body: t(`admin.sync.control.${action.confirm}`), action: name })) start(action.call);
}

/* While a run is active the page refreshes itself, so progress is visible without reloading. */
let poll = null;
watch(activeRun, (run) => {
    if (run && !poll) {
        poll = window.setInterval(() => status.load(), 5000);
    } else if (!run && poll) {
        window.clearInterval(poll);
        poll = null;
        completeness.load();
        errors.load();
    }
});
onBeforeUnmount(() => { if (poll) window.clearInterval(poll); });

const runLabel = (run) => t(`admin.sync.run.modes.${run.mode}`, {}, run.mode);

/*
 * `sales_order_lines` is a table name, not a thing a person asked for. The reader sees
 * "Sales order lines" and the raw key stays in the tooltip for whoever is debugging.
 */
const stepName = (key) => t(`admin.sync.steps.${key}`, {}, key);

const staleAfter = computed(() => (meta.value?.stale_after_multiple
    ? t('admin.sync.staleAfter', { n: meta.value.stale_after_multiple })
    : null));

/*
 * The one failure most of this account's data sets are sitting on.
 *
 * Thirty data sets on one cause is one fact, and the original screen said it thirty times as a
 * column of counts. The server already resolves each step's token into what happened, whether it
 * recurs and what to do, so this only has to find the cause the most data sets share — and say it
 * once, above the table, where the owner is looking.
 *
 * Ties are broken by whichever comes first, which is arbitrary and does not matter: with two
 * causes neither is "the" cause, and both appear in the table below with their own words.
 */
/*
 * A sentence the server wrote in both languages, in the reader's.
 *
 * The diagnosis travels bilingual rather than resolved — this payload is read by two clients and
 * is cached and re-read, so a sentence resolved against the request's locale would be the wrong
 * one as soon as either happened. Reading it is this one line, not a ternary at five call sites.
 */
function said(pair) {
    if (!pair) return '';

    return pair[locale.value === 'ar' ? 'ar' : 'en'] ?? pair.en ?? '';
}

/* The newest failure this account recorded, as the server redacted it. */
const lastError = computed(() => payload.value?.last_error ?? null);

const dominantFailure = computed(() => {
    const byCategory = new Map();

    for (const step of steps.value) {
        if (!step.last_failure || !step.consecutive_failures) continue;

        const seen = byCategory.get(step.last_failure.category);
        if (seen) seen.datasets += 1;
        else byCategory.set(step.last_failure.category, { ...step.last_failure, datasets: 1 });
    }

    return [...byCategory.values()].sort((a, b) => b.datasets - a.datasets)[0] ?? null;
});

/** The evidence the advice points at: what threw, where, and what it said. */
const evidence = computed(() => [
    { key: 'message', label: t('admin.sync.diagnosis.message'), value: lastError.value?.message },
    { key: 'threw', label: t('admin.sync.diagnosis.threw'), value: lastError.value?.exception },
    { key: 'stage', label: t('admin.sync.diagnosis.stage'), value: lastError.value?.stage },
    { key: 'model', label: t('admin.sync.step'), value: lastError.value?.model },
].filter(({ value }) => value));

/* ── What leads ─────────────────────────────────────────────────────────────────────────── */

const isWell = ({ state }) => state === 'fresh' || state === 'healthy';
const onTime = computed(() => steps.value.filter(isWell).length);
/** The same for the drawing of what comes in: on time, late, failing, or never here. */
const LOOM = { fresh: 'on', healthy: 'on', failing: 'wrong', never: 'never', never_synced: 'never' };
/** The matters what is read is about, by the first part of the name Odoo gives the table. */
const MATTERS = [['money', /^account\./], ['sales', /^(sale|crm)\./], ['purchases', /^purchase\./], ['goods', /^(stock|product|uom)\./], ['people', /./]];
const matterOf = (model) => MATTERS.find(([, holds]) => holds.test(model ?? ''))?.[0] ?? 'people';
const loom = computed(() => {
    const all = (payload.value?.steps ?? []).map(({ step_key: key, model, state }) => ({ key, name: stepName(key), matter: matterOf(model), state: LOOM[state] ?? 'late' }));

    return MATTERS.map(([key]) => ({ key, name: t(`admin.sync.matters.${key}`), sets: all.filter(({ matter }) => matter === key) })).filter(({ sets }) => sets.length > 0);
});
/** The ones whose last success is furthest back, the never-read before all others. */
const longest = computed(() => {
    if (meta.value?.overall === 'healthy') return [];
    const waited = ({ seconds_since_success: age }) => age ?? Number.POSITIVE_INFINITY;

    return steps.value.filter((step) => !isWell(step)).sort((a, b) => waited(b) - waited(a)).slice(0, NAMED);
});
/** The matter that is pressed in the drawing: the list under it holds the sets of data it is about. */
const narrow = useNarrow('row');
const matter = ref(null);
const matterName = computed(() => (matter.value === null ? null : t(`admin.sync.matters.${matter.value}`)));
const read = computed(() => worstFirst(
    [...steps.value].filter(({ model }) => matter.value === null || matterOf(model) === matter.value).sort((a, b) => (b.unique_records ?? 0) - (a.unique_records ?? 0)),
    ({ state }) => HOW_BAD[state] ?? 3,
));
const loomWords = computed(() => ({ on: t('admin.sync.onTime'), late: t('admin.sync.stale'), wrong: t('admin.sync.failing'), never: t('admin.sync.never_synced') }));
/** Seconds since anything of this account arrived, or null where nothing ever did. */
const newest = computed(() => {
    const ages = steps.value.map((step) => step.seconds_since_success).filter((age) => typeof age === 'number');

    return ages.length ? Math.min(...ages) : null;
});
/** So many names are taken in at a glance; the table under it holds them all. */
const NAMED = 3;

/** What is known of the account itself. That it is read live and answers is the usual state, and is said by the figure. */
const about = computed(() => {
    const { connection } = payload.value;
    const days = connection?.api_key_days_remaining ?? null;

    return [
        { key: 'state', label: t('admin.sync.state'), value: connection?.health_state ? t(`admin.odoo.health.${connection.health_state}`, {}, connection.health_state) : null, sentence: true },
        { key: 'provider', label: t('admin.odoo.accounts'), value: t(connection?.provider === 'mock' ? 'admin.odoo.providerMock' : 'admin.odoo.providerJson2'), note: connection?.is_demo ? t('freshness.demoBody') : null, sentence: true },
        { key: 'off', label: t('admin.odoo.accountActive'), value: connection?.is_active === false ? t('admin.odoo.accountDisabled') : null, sentence: true },
        { key: 'reads', label: t('admin.sync.readsOnly'), value: connection?.read_only_verified ? t('admin.odoo.readOnlyVerified') : null, sentence: true },
        { key: 'key', label: t('admin.odoo.apiKey'), value: days === null ? null : `${n(days)} ${t('inventory.daysRemaining')}`, sentence: true },
    ];
});

/** Whether the whole history was read, in one sentence, where that is known. */
const historySays = computed(() => {
    if (history.value?.complete) return t('admin.sync.history.completeBody', { date: formatDateTime(history.value.completed_at, locale.value) });
    if (!history.value || payload.value.connection?.is_demo || firstReading.value?.state !== 'ended') return null;

    return `${t('admin.sync.history.incompleteTitle')}. ${t('admin.sync.history.incompleteBody', { done: history.value.steps_complete, total: history.value.steps_applicable })}`;
});

/* ── The tables ─────────────────────────────────────────────────────────────────────────── */

/** Where every set of data stands the same, the panel over the table has said it. */
const allAlike = computed(() => steps.value.length > 1 && steps.value.every(({ state }) => state === steps.value[0].state && state !== 'failing'));

/** What is not ordinary about a data set: that it lags or fails, and how much of its history is missing. */
function standingOf(row) {
    return [
        isWell(row) || allAlike.value ? null : t(`admin.sync.${row.state}`, {}, row.state),
        row.coverage && row.coverage !== 'full_import_complete' ? t(`admin.sync.coverage.${row.coverage}`, {}, row.coverage) : null,
    ].filter(Boolean).join('. ');
}

/** Where all of them arrived in the same hour that is said once over the list, and a row says only how much it holds. */
const agesAlike = computed(() => steps.value.length > 1 && steps.value.every(({ seconds_since_success: age }) => typeof age === 'number') && new Set(steps.value.map(({ seconds_since_success: age }) => formatAge(age, tn))).size === 1);
const ageOfAll = computed(() => (agesAlike.value ? t('admin.sync.allArrived', { age: formatAge(steps.value[0].seconds_since_success, tn) }) : null));

const stepColumns = computed(() => [
    { key: 'step_key', label: t('admin.sync.step'), primary: true, prose: true },
    ...(agesAlike.value ? [] : [{ key: 'last_success_at', label: t('admin.sync.lastSuccess'), nowrap: true }]),
    { key: 'unique_records', label: t('admin.sync.mirrored'), align: 'end', numeric: true, figure: true, share: inView(read.value, (row) => row.unique_records), hue: 'teal' },
    ...(steps.value.some((row) => row.consecutive_failures) ? [{ key: 'consecutive_failures', label: t('admin.sync.errors'), align: 'end', numeric: true, nothing: (row) => !row.consecutive_failures }] : []),
]);

const jobColumns = computed(() => [
    { key: 'step_key', label: t('admin.sync.step'), primary: true, prose: true },
    { key: 'started_at', label: t('admin.sync.lastRun'), nowrap: true },
    { key: 'records_read', label: t('admin.sync.run.read'), align: 'end', numeric: true },
    { key: 'records_inserted', label: t('admin.sync.run.inserted'), align: 'end', numeric: true },
    { key: 'records_updated', label: t('admin.sync.run.updated'), align: 'end', numeric: true },
    { key: 'records_skipped', label: t('admin.sync.skipped'), align: 'end', numeric: true },
    { key: 'duration_ms', label: t('admin.sync.durationMs'), align: 'end', numeric: true },
]);

const checkColumns = computed(() => [
    { key: 'step_key', label: t('admin.sync.step'), primary: true, prose: true },
    { key: 'source_count', label: t('admin.sync.completeness.source'), align: 'end', numeric: true },
    { key: 'local_count', label: t('admin.sync.completeness.mirror'), align: 'end', numeric: true },
    { key: 'missing_count', label: t('admin.sync.completeness.missing'), align: 'end', numeric: true },
    { key: 'unexpected_count', label: t('admin.sync.completeness.unexpected'), align: 'end', numeric: true },
    { key: 'demo_count', label: t('admin.sync.completeness.demo'), align: 'end', numeric: true },
]);
const checksSay = computed(() => {
    if (!completeness.data.value) return '';
    return checksMeta.value?.checked_at ? t('admin.sync.completeness.checkedAt', { date: formatDateTime(checksMeta.value.checked_at, locale.value) }) : t('admin.sync.completeness.none');
});

const errorColumns = computed(() => [
    { key: 'message', label: t('admin.audit.context'), primary: true, prose: true },
    { key: 'occurred_at', label: t('admin.audit.when'), nowrap: true },
]);

/** What a run came to, a line each. */
const factsOf = (run) => [
    { key: 'steps', label: t('admin.sync.step'), value: `${t('admin.sync.run.steps', { done: run.steps_done, total: run.steps_total })}. ${t('admin.sync.run.succeeded', { n: run.steps_succeeded ?? run.steps_done })}`, note: run.steps_failed > 0 ? t('admin.sync.run.failed', { n: run.steps_failed }) : null, sentence: true },
    ...[['pages', 'pages_processed'], ['read', 'records_read'], ['inserted', 'records_inserted'], ['updated', 'records_updated'], ['skipped', 'records_skipped']]
        .map(([key, field]) => ({ key, label: t(`admin.sync.run.${key}`), value: n(run[field]) })),
];
const lastRunSays = computed(() => [
    runLabel(lastRun.value),
    t(`admin.sync.run.statuses.${lastRun.value.status}`, {}, lastRun.value.status),
    lastRun.value.finished_at ? formatDateTime(lastRun.value.finished_at, locale.value) : null,
].filter(Boolean).join('. '));

const runNow = () => start(() => admin.runSync({ mode: 'incremental', ...scope() }), 'admin.sync.running');

/* Re-runs only the data sets whose last run failed or stopped part-way. What already
   imported is kept; a checkpoint moves only when its data set succeeds. */
const retryFailed = () => start(() => admin.runSync({ failed_only: true, ...scope() }), 'admin.sync.retryQueued', { n: failedSteps.value.length });

/* The endpoint takes explicit ids, not a blanket "all" — resolving an error is a judgement
   about a specific failure, and this sends exactly the ones on screen. */
async function resolveVisible() {
    const ids = errorRows.value.map((row) => row.id);
    if (!ids.length) return;
    try {
        await admin.resolveSyncErrors({ ids, ...scope() });
        await errors.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

/*
 * Switching account reloads all three panels together.
 *
 * Separately would leave the steps table describing one account while the errors table below
 * it described another, under a single heading — a page that is wrong in a way the reader
 * cannot see. The poll that runs while a synchronisation is active uses the same `scope()`,
 * so it follows the chosen account rather than drifting back to the server's default.
 */
function reloadAll() {
    status.load();
    errors.load();
    completeness.load();
}

function chooseAccount(value) {
    const id = parseConnectionId(value);
    if (id === null || id === connectionId.value) return;

    connectionId.value = id;
    if (parseConnectionId(route.query.connection) !== id) {
        router.replace({ query: { ...route.query, connection: String(id) } });
    }
    reloadAll();
}

/* An alert can name another account while its reader is already on this page. */
watch(() => route.query.connection, chooseAccount);

onMounted(async () => {
    const first = await status.load();
    errors.load();
    completeness.load();

    /*
     * Adopt the account the server just answered for, rather than guessing which one it
     * picked. Its fallback is the first ACTIVE account by id, so an installation whose
     * oldest account has been disabled is reporting on the second — and a picker that
     * assumed the first would name one account over another account's figures, which is the
     * one failure this picker exists to prevent. The server names the account in its own
     * payload; that answer is taken as given.
     */
    connectionId.value = first?.data?.connection?.id ?? connectionId.value;
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.sync.title')" :purpose="[t('admin.sync.accountScope'), t('admin.sync.mirroredHint'), staleAfter].filter(Boolean)" />
        <!-- Which account this page is about: a choice only where more than one is connected. With one, every figure is about it already. -->
        <BarField v-if="accountOptions.length > 1" :label="t('admin.sync.account')" for-id="sync-account">
            <UiSelect id="sync-account" :model-value="connectionId === null ? '' : String(connectionId)" :options="accountOptions" :disabled="running || !!activeRun" @update:model-value="chooseAccount" />
        </BarField>

        <StateBlock v-if="status.blocked.value" :state="status.state.value" page @retry="status.load" />
        <PageComing v-else-if="!payload" state="loading" :wide="8" :rows="[230, 180]" />

        <template v-else>
            <Gripping form="step" :wide="8" :rows="[230, 180]">
                <template #lead="{ grips }">
                <Tile :title="t('admin.sync.arrives')" :period="payload.connection?.name" rank="lead" :wide="12" :grips="grips">
                    <div class="comes">
                        <div class="comes__says">
                            <p class="lead"><bdi>{{ n(onTime) }}</bdi><span class="lead__of">{{ t('admin.sync.ofAll', { total: n(steps.length) }) }}</span></p>
                            <p>{{ t('admin.sync.onTime') }}</p>
                            <p>{{ newest === null ? t('admin.sync.diagnosis.neverSynchronised') : t('admin.sync.newest', { age: formatAge(newest, tn) }) }}</p>
                        </div>
                        <DataLoom v-if="loom.length > 0" v-model:chosen="matter" :groups="loom" :words="loomWords" />
                    </div>

                    <template #foot>
                        <div v-if="canRun" class="acts">
                            <UiButton variant="primary" :loading="running" :disabled="!!activeRun" :title="t('admin.sync.control.incrementalHint')" @click="runNow">{{ t('admin.sync.control.incremental') }}</UiButton>
                            <UiButton v-if="failedSteps.length" :loading="running" :disabled="!!activeRun" @click="retryFailed">{{ t('admin.sync.retryFailed', { n: failedSteps.length }) }}</UiButton>
                        </div>
                    </template>
                </Tile>
                </template>
                <template #beside="{ grips }">

                <!-- Nothing is read until this is done, by hand or on schedule. The rest below follows from it. -->
                <Tile v-if="blocking" rank="signal" :title="t('admin.sync.diagnosis.blockedTitle')" :wide="12" :grips="grips">
                    <p class="wrong">{{ said(blocking.step_title) }}</p>
                    <p>{{ said(blocking.reason_text) }}</p>
                    <UiButton v-if="auth.can('admin.manage_odoo')" class="acts--foot" variant="primary" @click="router.push(setupLink)">{{ t('admin.sync.diagnosis.open') }}</UiButton>
                </Tile>
                <!-- One cause, said once: how many data sets are on it, whether it mends itself, and what to do. -->
                <Tile v-else-if="dominantFailure" rank="signal" :title="t('admin.sync.diagnosis.failingTitle')" :wide="12" :grips="grips">
                    <p class="wrong">{{ said(dominantFailure.title) }}</p>
                    <p>{{ tn('admin.sync.diagnosis.datasets', dominantFailure.datasets, { n: dominantFailure.datasets }) }}. {{ t(`admin.sync.diagnosis.${dominantFailure.permanent ? 'permanent' : 'transient'}`) }}.</p>
                    <p>{{ t('admin.sync.diagnosis.whatToDo') }}: {{ said(dominantFailure.fix) }}</p>
                    <!-- The evidence that advice points at, already redacted where it is stored. -->
                        <details v-if="evidence.length" class="evidence at-foot">
                            <summary>{{ t('admin.sync.diagnosis.message') }}</summary>
                            <dl><div v-for="one in evidence" :key="one.key"><dt>{{ one.label }}</dt><dd><bdi>{{ one.value }}</bdi></dd></div></dl>
                        </details>
                </Tile>
                <!-- Which of them have waited longest. How many are late stands in the figure that leads. -->
                <Tile v-else-if="longest.length" hue="amber" :title="t('admin.sync.latest')" :wide="12" :grips="grips">
                    <ol class="latest"><li v-for="row in longest" :key="row.step_key"><span>{{ stepName(row.step_key) }}</span><bdi>{{ row.seconds_since_success === null ? t('admin.sync.never_synced') : formatAge(row.seconds_since_success, tn) }}</bdi></li></ol>
                    <p v-if="staleAfter" class="at-foot">{{ staleAfter }}</p>
                </Tile>
                <Tile v-else hue="teal" :title="t('admin.sync.healthy')" :wide="12" :grips="grips"><p>{{ newest === null ? '' : t('admin.sync.newest', { age: formatAge(newest, tn) }) }}</p></Tile>
                </template>
                <Tile :title="t('admin.sync.account')" :period="payload.connection?.name" :wide="12">
                    <AccountHealth :health="payload.connection?.health" />
                    <FactList :facts="about" />
                    <!-- What the last run came to, a dot for each set of data it was to read. -->
                    <div v-if="lastRun && !activeRun && lastRun.steps_total > 0" class="ran">
                        <DotCount :count="lastRun.steps_succeeded ?? lastRun.steps_done" :of="lastRun.steps_total" :lines="2" hue="teal" />
                    </div>
                </Tile>
            </Gripping>

            <!--
                Processed is not succeeded. `steps_done` counts the data sets that finished, failures included, which is progress
                through a queue and not through the work. The bar is drawn from the ones that succeeded, and what failed is a
                figure of its own.
            -->
            <Sheet v-if="activeRun" :title="t('admin.sync.run.title')" :period="`${runLabel(activeRun)}. ${t(`admin.sync.run.statuses.${activeRun.status}`, {}, activeRun.status)}`">
                <SheetPart>
                    <p role="status">{{ t('admin.sync.run.steps', { done: activeRun.steps_done, total: activeRun.steps_total }) }}<template v-if="activeRun.current_step">. {{ t('admin.sync.run.current') }}: {{ stepName(activeRun.current_step) }}</template></p>
                    <progress v-if="activeRun.steps_total > 0" class="bar" :max="activeRun.steps_total" :value="activeRun.steps_succeeded ?? activeRun.steps_done" :aria-label="t('admin.sync.run.title')" />
                    <FactList :facts="factsOf(activeRun)" />
                </SheetPart>
            </Sheet>

            <FirstReading v-if="firstReading" :reading="firstReading" />

            <div class="held" :class="{ 'held--alone': !canRun }">
                <Sheet :title="t('admin.sync.step')" :period="matterName" :notes="[ageOfAll, historySays, narrow && stepColumns.length === 2 ? t('admin.sync.barsAre') : null]">
                    <SheetPart flush>
                        <DataTable :class="{ 'sets--one': stepColumns.length === 2 }" :columns="stepColumns" :rows="read" row-key="step_key" :most="many(steps, ({ state }) => state === 'failing')">
                            <!-- What a data set is failing on stands under its name, with whether it will mend itself. -->
                            <template #cell-step_key="{ row }">
                                <span :title="row.step_key">{{ stepName(row.step_key) }}</span>
                                <span v-if="standingOf(row)" class="under" :class="{ 'under--bad': row.state === 'failing' }">{{ standingOf(row) }}</span>
                                <span v-if="row.last_failure && row.consecutive_failures" class="under">{{ said(row.last_failure.title) }}. {{ t(`admin.sync.diagnosis.${row.last_failure.permanent ? 'permanent' : 'transient'}`) }}.</span>
                            </template>
                            <template #cell-last_success_at="{ row }"><span :title="formatDateTime(row.last_success_at, locale)">{{ formatAge(row.seconds_since_success, tn) }}</span></template>
                            <template #cell-unique_records="{ row }">{{ row.unique_records === null || row.unique_records === undefined ? '—' : n(row.unique_records) }}</template>
                            <template #cell-consecutive_failures="{ row }">{{ row.consecutive_failures ? n(row.consecutive_failures) : '' }}</template>
                        </DataTable>
                    </SheetPart>
                </Sheet>
                <!-- The heavy actions, each asked once more before it begins. -->
                <Tile v-if="canRun" :title="t('admin.sync.control.title')" :wide="5">
                    <ul class="controls">
                        <li v-for="action in CONTROL_ACTIONS" :key="action.key">
                            <div>
                                <p>{{ t(`admin.sync.control.${action.key}`) }}</p>
                                <p class="quiet">{{ t(`admin.sync.control.${action.key}Hint`) }}</p>
                            </div>
                            <UiButton size="sm" :loading="running" :disabled="!!activeRun" :aria-label="calledBy(t('admin.sync.control.start'), t(`admin.sync.control.${action.key}`))" @click="control(action)">{{ t('admin.sync.control.start') }}</UiButton>
                        </li>
                    </ul>
                    <template #foot><p class="quiet">{{ t('admin.sync.control.body') }}</p></template>
                </Tile>
            </div>

            <!-- What is looked up and not watched: each part says what it stands at, and stands open where something is wrong in it. -->
            <Tile :title="t('admin.sync.lookedUp')" :wide="12"><FoldedLines>
                <!-- Where a step of the setup leads, what the data sets were failing on before it is still told, with what to do about it. -->
                <FoldedPart v-if="blocking && dominantFailure" :label="t('admin.sync.diagnosis.failingTitle')" :says="said(dominantFailure.title)" open>
                    <p>{{ tn('admin.sync.diagnosis.datasets', dominantFailure.datasets, { n: dominantFailure.datasets }) }}. {{ t(`admin.sync.diagnosis.${dominantFailure.permanent ? 'permanent' : 'transient'}`) }}.</p>
                    <p>{{ t('admin.sync.diagnosis.whatToDo') }}: {{ said(dominantFailure.fix) }}</p>
                    <FactList v-if="evidence.length" :facts="evidence.map((one) => ({ ...one, sentence: true }))" />
                </FoldedPart>
                <FoldedPart v-if="lastRun && !activeRun" :label="t('admin.sync.run.lastTitle')" :says="lastRunSays" :open="Boolean(lastRun.blocked_by_step && !blocking) || (lastRun.anything_synchronised === false && !lastRun.blocked_by_step)">
                    <!-- Blocked before it began: no data set was attempted, so the counts below describe nothing. -->
                    <div v-if="lastRun.blocked_by_step && !blocking" class="told">
                        <p>{{ t('admin.sync.diagnosis.blockedBody') }}</p>
                        <p>{{ t('admin.sync.diagnosis.nextStep') }}: {{ said(lastRun.blocked_by_step_title) }}. {{ said(lastRun.blocked_reason_text) }}</p>
                    </div>
                    <!-- Every data set processed and nothing stored is not a finished synchronisation. -->
                    <p v-else-if="lastRun.anything_synchronised === false && lastRun.finished_at" class="told">{{ t('admin.sync.run.nothingSynchronised') }}</p>
                    <FactList :facts="factsOf(lastRun)" />
                </FoldedPart>

                <InvoiceLines
                    :connection-id="connectionId"
                    :can-run="canRun"
                    :busy="running || !!activeRun"
                    @run="(sent) => start(() => admin.runSync({ ...sent, ...scope() }))"
                />

                <FoldedPart :label="t('admin.sync.errors')" :says="errors.data.value ? (errorRows.length ? tn('admin.sync.openErrors', errorRows.length) : t('admin.sync.noErrors')) : ''" :open="errorRows.length > 0">
                    <DataTable :columns="errorColumns" :rows="errorRows" :most="IN_VIEW" :loading="errors.isLoading.value && !errorRows.length" :state="errors.state.value" :empty-text="t('admin.sync.noErrors')" @retry="errors.load">
                        <template #cell-message="{ row }">
                            <bdi>{{ row.message }}</bdi>
                            <span class="under"><bdi class="mono">{{ row.model }}</bdi><template v-if="row.severity === 'critical'">. {{ t('admin.sync.severityCritical') }}</template></span>
                        </template>
                        <template #cell-occurred_at="{ row }">{{ formatDateTime(row.occurred_at, locale) }}</template>
                    </DataTable>
                    <div v-if="errorRows.length" class="acts acts--after">
                        <UiButton size="sm" @click="resolveVisible">{{ t('admin.sync.resolve') }}</UiButton>
                        <p class="quiet">{{ t('admin.sync.resolveSays') }}</p>
                    </div>
                </FoldedPart>

                <FoldedPart :label="t('admin.sync.completeness.title')" :says="checksSay" :open="checks.some(({ status: how }) => CHECK_TONES[how] === 'danger')">
                    <DataTable
                        :columns="checkColumns"
                        :rows="checks"
                        :most="many(checks, ({ status: how }) => CHECK_TONES[how] === 'danger')"
                        :loading="completeness.isLoading.value && !checks.length"
                        :state="completeness.state.value"
                        :empty-text="t('admin.sync.completeness.none')"
                    >
                        <template #cell-step_key="{ row }">
                            <span :title="row.missing_sample?.length ? `${t('admin.sync.completeness.sample')}: ${row.missing_sample.join(', ')}` : row.step_key">{{ stepName(row.step_key) }}</span>
                            <span class="under">{{ row.company_id === null ? t('admin.sync.completeness.all') : row.company_name }}</span>
                            <span v-if="row.status !== 'complete'" class="under" :class="{ 'under--bad': CHECK_TONES[row.status] === 'danger' }" :title="row.note ?? ''">{{ t(`admin.sync.completeness.statuses.${row.status}`, {}, row.status) }}</span>
                        </template>
                        <template #cell-source_count="{ row }">{{ row.source_count === null ? '—' : n(row.source_count) }}</template>
                        <template #cell-local_count="{ row }">{{ n(row.local_count) }}</template>
                        <template #cell-missing_count="{ row }">{{ row.missing_count === null ? '—' : n(row.missing_count) }}</template>
                        <template #cell-unexpected_count="{ row }">{{ row.unexpected_count === null ? '—' : n(row.unexpected_count) }}</template>
                        <template #cell-demo_count="{ row }">{{ n(row.demo_count) }}</template>
                    </DataTable>
                </FoldedPart>

                <FoldedPart :label="t('admin.sync.lastRun')" :says="jobs[0] ? formatDateTime(jobs[0].started_at, locale) : t('admin.sync.never_synced')">
                    <DataTable :columns="jobColumns" :rows="jobs" :most="IN_VIEW">
                        <template #cell-step_key="{ row }">
                            <span :title="row.step_key">{{ stepName(row.step_key) }}</span>
                            <span v-if="!['succeeded', 'completed'].includes(row.status)" class="under" :class="{ 'under--bad': row.status === 'failed' }">{{ t(`admin.sync.job${row.status.charAt(0).toUpperCase()}${row.status.slice(1)}`, {}, row.status) }}</span>
                            <span v-if="row.truncated" class="under under--bad">{{ t('admin.sync.truncated') }}</span>
                            <!-- Odoo left out so much of a table that nothing in it was marked as gone. -->
                            <span v-if="row.records_removal_refused" class="under under--bad" :title="t('admin.sync.notMarkedHint')">{{ t('admin.sync.notMarked', { n: n(row.records_removal_refused) }) }}</span>
                        </template>
                        <template #cell-started_at="{ row }">{{ formatDateTime(row.started_at, locale) }}</template>
                        <template #cell-records_read="{ row }">{{ n(row.records_read) }}</template>
                        <template #cell-records_inserted="{ row }">{{ n(row.records_inserted) }}</template>
                        <template #cell-records_updated="{ row }">{{ n(row.records_updated) }}</template>
                        <template #cell-records_skipped="{ row }"><span :title="row.skipped_sample?.length ? `${t('admin.sync.completeness.sample')}: ${row.skipped_sample.join(', ')}` : ''">{{ n(row.records_skipped) }}</span></template>
                        <template #cell-duration_ms="{ row }">{{ n(row.duration_ms) }}</template>
                    </DataTable>
                </FoldedPart>

                <FoldedPart v-if="notOffered.length" :label="t('admin.sync.notOffered.title')" :says="t('admin.sync.notOffered.hint')">
                    <FirstFew v-slot="{ rows: shown }" :rows="notOffered" :most="IN_VIEW">
                        <p v-for="row in shown" :key="row.step_key" class="quiet">{{ t(`admin.sync.notOffered.${row.reason}`, { name: stepName(row.step_key) }) }}</p>
                    </FirstFew>
                </FoldedPart>
            </FoldedLines></Tile>
        </template>
        <AskOnce :asked="asked" @answer="answer" />
    </PageBody>
</template>

<style scoped>
.at-foot { align-self: start; margin: auto 0 0; padding-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
p:has(+ .at-foot) { margin-block-end: var(--space-3); }
.comes { display: grid; gap: var(--space-5); }
@media (min-width: 900px) { .comes { grid-template-columns: minmax(10rem, 1fr) minmax(0, 4fr); align-items: center; } }
.comes p, .wrong, .wrong ~ p { margin: 0; line-height: var(--leading-body); }
.comes p + p, .wrong ~ p { margin-block-start: var(--space-1); }
.comes .lead { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.lead__of { font-size: var(--type-3); font-weight: 400; color: var(--text-3); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.latest { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.latest li { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.latest bdi { font-size: var(--type-1); font-weight: var(--weight-text); }
.wrong { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.acts--after { margin-block-start: var(--space-4); }
.acts--foot { align-self: start; margin-block-start: auto; }
.evidence summary { min-height: 32px; font-size: var(--type-1); cursor: pointer; }
.evidence dl { display: grid; gap: var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-1); }
.evidence dd { margin: 0; overflow-wrap: anywhere; }
.bar { inline-size: 100%; margin-block: var(--space-2) var(--space-4); }
.under { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); white-space: normal; }
.under--bad { color: var(--warning-text); }
.ran { margin-block-start: auto; padding-block-start: var(--space-4); }
.told { margin: 0 0 var(--space-4); max-width: 46rem; color: var(--warning-text); line-height: var(--leading-body); }
.told p { margin: 0; }
.held { display: grid; gap: var(--space-2); }
.held > * { min-width: 0; }
@media (min-width: 1100px) { .held:not(.held--alone) { grid-template-columns: repeat(12, minmax(0, 1fr)); } .held:not(.held--alone) > :first-child { grid-column: span 7; } }
/* Where a set of data says one figure alone, on a phone that stands beside its name; what it counts is the heading over the list. */
@media (max-width: 640px) {
    .sets--one :deep(.table tbody tr) { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); padding-block: var(--space-2); }
    .sets--one :deep(.table tbody td)::before { content: none; }
}
.controls { display: grid; flex: 1; align-content: space-between; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.controls li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-4); }
.controls p { margin: 0; }
</style>
