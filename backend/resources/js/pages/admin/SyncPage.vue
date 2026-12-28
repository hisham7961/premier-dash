<script setup>
/*
 * Synchronisation health.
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
import FirstFew from '../../components/FirstFew.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import DataTable from '../../components/DataTable.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import StateBlock from '../../components/StateBlock.vue';
import AccountHealth from '../../components/odoo/AccountHealth.vue';
import FirstReading from '../../components/odoo/FirstReading.vue';
import InvoiceLines from '../../components/odoo/InvoiceLines.vue';
import { HEALTH_TONES, parseConnectionId } from '../../components/odoo/connections.js';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime, formatAge, formatNumber, formatList } from '../../lib/format.js';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();
const { t, tn, locale } = useI18n();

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

const COVERAGE_TONES = {
    full_import_complete: 'positive', incremental_only: 'warning', in_progress: 'info', failed: 'danger',
    access_restricted: 'danger', unavailable: 'neutral', never_synced: 'neutral',
};
const CHECK_TONES = {
    complete: 'positive', incomplete: 'danger', incremental_only: 'warning', diverged: 'warning',
    in_progress: 'info', failed: 'danger', access_restricted: 'danger', unavailable: 'neutral', unverifiable: 'neutral',
};
const RUN_TONES = {
    queued: 'neutral', running: 'info', succeeded: 'positive', partial: 'warning', failed: 'danger', abandoned: 'danger',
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

function control(action) {
    if (window.confirm(t(`admin.sync.control.${action.confirm}`))) start(action.call);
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

// The server's own vocabulary for a checkpoint and for a job, each with the colour it
// should wear. `fresh` and `never_synced` are what the API actually sends; the older
// spellings stay so a stored job from before does not come out grey.
const STATE_TONES = {
    fresh: 'positive', healthy: 'positive', stale: 'warning', failing: 'danger',
    never_synced: 'neutral', never: 'neutral',
};
const JOB_TONES = {
    succeeded: 'positive', completed: 'positive', running: 'info', queued: 'neutral', failed: 'danger',
};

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

const stepColumns = computed(() => [
    { key: 'step_key', label: t('admin.sync.step') },
    { key: 'state', label: t('admin.sync.state'), align: 'center' },
    { key: 'last_success_at', label: t('admin.sync.lastSuccess'), nowrap: true },
    { key: 'coverage', label: t('admin.sync.coverage.title'), align: 'center' },
    { key: 'unique_records', label: t('admin.sync.mirrored'), align: 'end', numeric: true },
    { key: 'consecutive_failures', label: t('admin.sync.errors'), align: 'end', numeric: true },
    // What it is failing on, in words. The count beside it says how persistent; this says what.
    { key: 'last_failure', label: t('admin.sync.diagnosis.title'), sentence: true },
]);

const jobColumns = computed(() => [
    { key: 'step_key', label: t('admin.sync.step') },
    { key: 'status', label: t('admin.sync.state'), align: 'center' },
    { key: 'started_at', label: t('admin.sync.lastRun'), nowrap: true },
    { key: 'records_read', label: t('admin.sync.run.read'), align: 'end', numeric: true },
    { key: 'records_inserted', label: t('admin.sync.run.inserted'), align: 'end', numeric: true },
    { key: 'records_updated', label: t('admin.sync.run.updated'), align: 'end', numeric: true },
    { key: 'records_skipped', label: t('admin.sync.skipped'), align: 'end', numeric: true },
    { key: 'duration_ms', label: t('admin.sync.durationMs'), align: 'end', numeric: true },
]);

const checkColumns = computed(() => [
    { key: 'step_key', label: t('admin.sync.step') },
    { key: 'company_name', label: t('admin.sync.completeness.company') },
    { key: 'status', label: t('admin.sync.state'), align: 'center' },
    { key: 'source_count', label: t('admin.sync.completeness.source'), align: 'end', numeric: true },
    { key: 'local_count', label: t('admin.sync.completeness.mirror'), align: 'end', numeric: true },
    { key: 'missing_count', label: t('admin.sync.completeness.missing'), align: 'end', numeric: true },
    { key: 'unexpected_count', label: t('admin.sync.completeness.unexpected'), align: 'end', numeric: true },
    { key: 'demo_count', label: t('admin.sync.completeness.demo'), align: 'end', numeric: true },
]);

const errorColumns = computed(() => [
    { key: 'model', label: t('admin.sync.step'), mono: true },
    { key: 'severity', label: t('admin.sync.state'), align: 'center' },
    { key: 'message', label: t('admin.audit.context') },
    { key: 'occurred_at', label: t('admin.audit.when'), nowrap: true },
]);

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
        <PageHeader :title="t('admin.sync.title')" :subtitle="staleAfter">
            <template #actions>
                <!--
                    Which account this page is about. Drawn only when more than one is
                    connected: with one, every figure below is already about it and a picker
                    with a single entry would only suggest there is a choice to make. The
                    label is `sr-only` because the control sits beside the run buttons with no
                    room for a visible one, and an unlabelled select is a select a screen
                    reader announces as nothing.
                -->
                <template v-if="accountOptions.length > 1">
                    <label class="sr-only" for="sync-account">{{ t('admin.sync.account') }}</label>
                    <UiSelect
                        id="sync-account"
                        class="account"
                        :model-value="connectionId === null ? '' : String(connectionId)"
                        :options="accountOptions"
                        :disabled="running || !!activeRun"
                        @update:model-value="chooseAccount"
                    />
                </template>
                <UiButton v-if="canRun && failedSteps.length" size="sm" :loading="running" :disabled="!!activeRun" @click="retryFailed">
                    {{ t('admin.sync.retryFailed', { n: failedSteps.length }) }}
                </UiButton>
                <UiButton v-if="canRun" variant="primary" size="sm" :loading="running" :disabled="!!activeRun" :title="t('admin.sync.control.incrementalHint')" @click="runNow">
                    {{ t('admin.sync.control.incremental') }}
                </UiButton>
            </template>
        </PageHeader>

        <StateBlock v-if="status.blocked.value" :state="status.state.value" @retry="status.load" />
        <StateBlock v-else-if="!payload" state="loading" :rows="5" />

        <template v-else>
            <AlertBanner
                v-if="payload.connection?.is_demo"
                tone="warning"
                :title="t('freshness.demo')"
                :body="t('freshness.demoBody')"
            />
            <!-- Nothing is read until this is done, by hand or on schedule. The rest below follows from it. -->
            <AlertBanner v-if="blocking" tone="warning" :title="t('admin.sync.diagnosis.blockedTitle')">
                <p class="t-body-sm">{{ said(blocking.reason_text) }}</p>
                <p class="t-body-sm"><strong>{{ t('admin.sync.diagnosis.nextStep') }}:</strong> {{ said(blocking.step_title) }}</p>
                <template v-if="auth.can('admin.manage_odoo')" #actions>
                    <UiButton size="sm" @click="router.push(setupLink)">{{ t('admin.sync.diagnosis.open') }}</UiButton>
                </template>
            </AlertBanner>
            <AlertBanner
                v-else-if="meta?.overall !== 'healthy'"
                tone="warning"
                :title="t('admin.sync.stale')"
                :body="formatList((meta?.stale_steps ?? []).map(stepName), locale)"
            />

            <AlertBanner
                v-if="history && !history.complete && !payload.connection?.is_demo && firstReading?.state === 'ended'"
                tone="warning"
                :title="t('admin.sync.history.incompleteTitle')"
                :body="t('admin.sync.history.incompleteBody', { done: history.steps_complete, total: history.steps_applicable })"
            />
            <AlertBanner
                v-else-if="history?.complete"
                tone="positive"
                :title="t('admin.sync.history.completeTitle')"
                :body="t('admin.sync.history.completeBody', { date: formatDateTime(history.completed_at, locale) })"
            />

            <FirstReading v-if="firstReading" :reading="firstReading" />

            <UiCard v-if="canRun" :title="t('admin.sync.control.title')">
                <p class="hint">{{ t('admin.sync.control.body') }}</p>
                <div class="controls">
                    <div v-for="action in CONTROL_ACTIONS" :key="action.key" class="control">
                        <UiButton size="sm" :loading="running" :disabled="!!activeRun" @click="control(action)">
                            {{ t(`admin.sync.control.${action.key}`) }}
                        </UiButton>
                        <span class="hint">{{ t(`admin.sync.control.${action.key}Hint`) }}</span>
                    </div>
                </div>
            </UiCard>

            <UiCard v-for="run in [activeRun ?? lastRun].filter(Boolean)" :key="run.id" :title="activeRun ? t('admin.sync.run.title') : t('admin.sync.run.lastTitle')">
                <div class="chips">
                    <StatusChip tone="neutral" :label="runLabel(run)" />
                    <StatusChip :tone="RUN_TONES[run.status] ?? 'neutral'" :label="t(`admin.sync.run.statuses.${run.status}`, {}, run.status)" />
                    <StatusChip v-if="run.current_step" tone="info" :label="`${t('admin.sync.run.current')}: ${stepName(run.current_step)}`" />
                </div>
                <!--
                    Blocked before it began: no data set was attempted, so the counts below describe
                    nothing. Said first and in words, with the step that unblocks it.
                -->
                <AlertBanner v-if="run.blocked_by_step && !blocking" tone="warning" :title="t('admin.sync.diagnosis.blockedTitle')">
                    <p>{{ t('admin.sync.diagnosis.blockedBody') }}</p>
                    <p><strong>{{ t('admin.sync.diagnosis.nextStep') }}:</strong> {{ said(run.blocked_by_step_title) }}</p>
                    <p>{{ said(run.blocked_reason_text) }}</p>
                </AlertBanner>

                <!--
                    Processed is not succeeded. `steps_done` counts the data sets that finished,
                    failures included — which is progress through a queue and not progress through
                    the work — and a run in which all thirty failed read thirty of thirty with a
                    full bar beside it. The bar is now drawn from the ones that actually succeeded,
                    and what failed is a second, red figure rather than nothing at all.
                -->
                <dl class="progress">
                    <div><dt>{{ t('admin.sync.run.steps', { done: run.steps_done, total: run.steps_total }) }}</dt>
                        <!-- No bar over a run that attempted nothing: an empty bar on 0 of 0 reads
                             as a run that is about to start, and this one never will. -->
                        <dd v-if="run.steps_total > 0"><progress :max="run.steps_total" :value="run.steps_succeeded ?? run.steps_done" :class="{ failing: run.steps_failed > 0 }" /></dd>
                        <dd v-else>—</dd></div>
                    <div><dt>{{ t('admin.sync.run.succeeded', { n: run.steps_succeeded ?? run.steps_done }) }}</dt>
                        <dd :class="{ bad: run.steps_failed > 0 }">{{ t('admin.sync.run.failed', { n: run.steps_failed }) }}</dd></div>
                    <div><dt>{{ t('admin.sync.run.pages') }}</dt><dd>{{ formatNumber(run.pages_processed, { locale }) }}</dd></div>
                    <div><dt>{{ t('admin.sync.run.read') }}</dt><dd>{{ formatNumber(run.records_read, { locale }) }}</dd></div>
                    <div><dt>{{ t('admin.sync.run.inserted') }}</dt><dd>{{ formatNumber(run.records_inserted, { locale }) }}</dd></div>
                    <div><dt>{{ t('admin.sync.run.updated') }}</dt><dd>{{ formatNumber(run.records_updated, { locale }) }}</dd></div>
                    <div><dt>{{ t('admin.sync.run.skipped') }}</dt><dd>{{ formatNumber(run.records_skipped, { locale }) }}</dd></div>
                </dl>
                <!-- Every data set processed and nothing stored is not a finished synchronisation. -->
                <p v-if="run.anything_synchronised === false && !run.blocked_by_step && run.finished_at" class="warn">
                    {{ t('admin.sync.run.nothingSynchronised') }}
                </p>
            </UiCard>

            <InvoiceLines
                :connection-id="connectionId"
                :can-run="canRun"
                :busy="running || !!activeRun"
                @run="(payload) => start(() => admin.runSync({ ...payload, ...scope() }))"
            />

            <!-- The account every figure on this page belongs to, said once, in words. -->
            <UiCard
                :title="payload.connection?.name"
                :subtitle="accountOptions.length > 1 ? t('admin.sync.accountScope') : null"
            >
                <div class="chips">
                    <StatusChip :tone="HEALTH_TONES[payload.connection?.health_state] ?? 'neutral'" :label="payload.connection?.health_state ? t(`admin.odoo.health.${payload.connection.health_state}`, {}, payload.connection.health_state) : '—'" />
                    <StatusChip tone="neutral" :label="payload.connection?.provider === 'mock' ? t('admin.odoo.providerMock') : t('admin.odoo.providerJson2')" />
                    <StatusChip
                        v-if="payload.connection?.read_only_verified"
                        tone="positive"
                        :label="t('admin.odoo.readOnlyVerified')"
                    />
                    <StatusChip
                        v-if="payload.connection?.api_key_days_remaining !== null"
                        :tone="payload.connection.api_key_days_remaining <= 14 ? 'warning' : 'neutral'"
                        :label="`${payload.connection.api_key_days_remaining} ${t('inventory.daysRemaining')}`"
                    />
                    <StatusChip v-if="payload.connection?.is_active === false" tone="neutral" :label="t('admin.odoo.accountDisabled')" />
                </div>
                <AccountHealth class="health" :health="payload.connection?.health" />
            </UiCard>

            <!--
                One cause, said once. The table below says it per data set; this says how many are
                on it and what to do, which is the sentence the owner was missing.
            -->
            <UiCard v-if="dominantFailure" :title="t('admin.sync.diagnosis.failingTitle')">
                <div class="chips">
                    <StatusChip tone="neutral" :label="tn('admin.sync.diagnosis.datasets', dominantFailure.datasets, { n: dominantFailure.datasets })" />
                    <StatusChip
                        :tone="dominantFailure.permanent ? 'danger' : 'warning'"
                        :label="t(`admin.sync.diagnosis.${dominantFailure.permanent ? 'permanent' : 'transient'}`)"
                    />
                </div>
                <p><strong>{{ said(dominantFailure.title) }}</strong></p>
                <p class="t-label">{{ t('admin.sync.diagnosis.whatToDo') }}</p>
                <p>{{ said(dominantFailure.fix) }}</p>

                <!--
                    The evidence that advice points at. Every category's `fix` ends by naming the
                    sanitised message and the stage, and until an owner photographed a real account
                    in this state neither was on this screen — so "the cause has not been classified"
                    was a true sentence nobody could act on. The three facts are already redacted
                    where they are stored.
                -->
                <dl v-if="lastError" class="evidence">
                    <div v-if="lastError.exception">
                        <dt>{{ t('admin.sync.diagnosis.threw') }}</dt><dd><code>{{ lastError.exception }}</code></dd>
                    </div>
                    <div v-if="lastError.stage">
                        <dt>{{ t('admin.sync.diagnosis.stage') }}</dt><dd>{{ lastError.stage }}</dd>
                    </div>
                    <div v-if="lastError.model">
                        <dt>{{ t('admin.sync.step') }}</dt><dd><code>{{ lastError.model }}</code></dd>
                    </div>
                    <div v-if="lastError.message" class="evidence__wide">
                        <dt>{{ t('admin.sync.diagnosis.message') }}</dt><dd>{{ lastError.message }}</dd>
                    </div>
                </dl>
            </UiCard>

            <UiCard :title="t('admin.sync.step')" :padded="false">
                <DataTable :columns="stepColumns" :rows="steps" row-key="step_key" :most="many(steps, ({ state }) => state === 'failing')">
                    <template #cell-step_key="{ row }">
                        <span :title="row.step_key">{{ stepName(row.step_key) }}</span>
                    </template>
                    <template #cell-state="{ row }">
                        <StatusChip :tone="STATE_TONES[row.state] ?? 'neutral'" :label="t(`admin.sync.${row.state}`, {}, row.state)" />
                    </template>
                    <!--
                        What this data set is failing on, said by the server in the reader's own
                        language, with whether it will fix itself. A dash where it has not failed —
                        the field is absent, never a token, and an absent field reads as a dash and
                        not as `undefined`.
                    -->
                    <template #cell-last_failure="{ row }">
                        <template v-if="row.last_failure && row.consecutive_failures">
                            <span>{{ said(row.last_failure.title) }}</span>
                            <StatusChip
                                :tone="row.last_failure.permanent ? 'danger' : 'warning'"
                                :label="t(`admin.sync.diagnosis.${row.last_failure.permanent ? 'permanent' : 'transient'}`)"
                            />
                        </template>
                        <span v-else>—</span>
                    </template>
                    <template #cell-last_success_at="{ row }">
                        <span :title="formatDateTime(row.last_success_at, locale)">
                            {{ formatAge(row.seconds_since_success, tn) }}
                        </span>
                    </template>
                    <template #cell-coverage="{ row }">
                        <!--
                            A dash when the server sent no coverage, never a translation key.
                            `t(key, {}, fallback)` falls back to the third argument, and the
                            fallback here was `row.coverage` itself — which, when the field is
                            the one that is missing, is `undefined`, so the reader was shown
                            `admin.sync.coverage.undefined` on every row. A missing field reads
                            as the same em-dash every other column uses for one.
                        -->
                        <StatusChip
                            v-if="row.coverage"
                            :tone="COVERAGE_TONES[row.coverage] ?? 'neutral'"
                            :label="t(`admin.sync.coverage.${row.coverage}`, {}, row.coverage)"
                        />
                        <span v-else class="muted">—</span>
                    </template>
                    <template #cell-unique_records="{ row }">
                        <span :title="t('admin.sync.mirroredHint')">{{ row.unique_records === null ? '—' : formatNumber(row.unique_records, { locale }) }}</span>
                    </template>
                </DataTable>
            </UiCard>

            <UiCard v-if="notOffered.length" :title="t('admin.sync.notOffered.title')" :subtitle="t('admin.sync.notOffered.hint')">
                <FirstFew v-slot="{ rows: shown }" :rows="notOffered" :most="IN_VIEW">
                    <p v-for="row in shown" :key="row.step_key" class="t-body-sm">
                        {{ t(`admin.sync.notOffered.${row.reason}`, { name: stepName(row.step_key) }) }}
                    </p>
                </FirstFew>
            </UiCard>

            <UiCard :title="t('admin.sync.lastRun')" :padded="false">
                <DataTable :columns="jobColumns" :rows="jobs" :most="IN_VIEW">
                    <template #cell-step_key="{ row }">
                        <span :title="row.step_key">{{ stepName(row.step_key) }}</span>
                    </template>
                    <template #cell-status="{ row }">
                        <StatusChip :tone="JOB_TONES[row.status] ?? 'neutral'" :label="t(`admin.sync.job${row.status.charAt(0).toUpperCase()}${row.status.slice(1)}`, {}, row.status)" />
                    </template>
                    <template #cell-started_at="{ row }">{{ formatDateTime(row.started_at, locale) }}</template>
                    <template #cell-records_read="{ row }">{{ formatNumber(row.records_read, { locale }) }}</template>
                    <template #cell-records_inserted="{ row }">{{ formatNumber(row.records_inserted, { locale }) }}</template>
                    <template #cell-records_updated="{ row }">{{ formatNumber(row.records_updated, { locale }) }}</template>
                    <template #cell-records_skipped="{ row }">
                        <span :title="row.skipped_sample?.length ? `${t('admin.sync.completeness.sample')}: ${row.skipped_sample.join(', ')}` : ''">
                            {{ formatNumber(row.records_skipped, { locale }) }}
                        </span>
                        <StatusChip v-if="row.truncated" tone="warning" :label="t('admin.sync.truncated')" />
                        <!-- Odoo left out so much of a table that nothing in it was marked as gone. -->
                        <StatusChip
                            v-if="row.records_removal_refused"
                            tone="warning"
                            :label="t('admin.sync.notMarked', { n: formatNumber(row.records_removal_refused, { locale }) })"
                            :title="t('admin.sync.notMarkedHint')"
                        />
                    </template>
                    <template #cell-duration_ms="{ row }">{{ formatNumber(row.duration_ms, { locale }) }}</template>
                </DataTable>
            </UiCard>

            <UiCard :title="t('admin.sync.completeness.title')" :subtitle="checksMeta?.checked_at ? t('admin.sync.completeness.checkedAt', { date: formatDateTime(checksMeta.checked_at, locale) }) : null" :padded="false">
                <DataTable
                    :columns="checkColumns"
                    :rows="checks"
                    :most="many(checks, ({ status }) => CHECK_TONES[status] === 'danger')"
                    :loading="completeness.isLoading.value && !checks.length"
                    :empty-text="t('admin.sync.completeness.none')"
                >
                    <template #cell-step_key="{ row }">
                        <span :title="row.missing_sample?.length ? `${t('admin.sync.completeness.sample')}: ${row.missing_sample.join(', ')}` : row.step_key">{{ stepName(row.step_key) }}</span>
                    </template>
                    <template #cell-company_name="{ row }">{{ row.company_id === null ? t('admin.sync.completeness.all') : row.company_name }}</template>
                    <template #cell-status="{ row }">
                        <StatusChip :tone="CHECK_TONES[row.status] ?? 'neutral'" :label="t(`admin.sync.completeness.statuses.${row.status}`, {}, row.status)" :title="row.note ?? ''" />
                    </template>
                    <template #cell-source_count="{ row }">{{ row.source_count === null ? '—' : formatNumber(row.source_count, { locale }) }}</template>
                    <template #cell-local_count="{ row }">{{ formatNumber(row.local_count, { locale }) }}</template>
                    <template #cell-missing_count="{ row }">{{ row.missing_count === null ? '—' : formatNumber(row.missing_count, { locale }) }}</template>
                    <template #cell-unexpected_count="{ row }">{{ row.unexpected_count === null ? '—' : formatNumber(row.unexpected_count, { locale }) }}</template>
                    <template #cell-demo_count="{ row }">{{ formatNumber(row.demo_count, { locale }) }}</template>
                </DataTable>
            </UiCard>

            <UiCard :title="t('admin.sync.errors')" :padded="false">
                <template #actions>
                    <UiButton v-if="errorRows.length" size="sm" @click="resolveVisible">{{ t('admin.sync.resolve') }}</UiButton>
                </template>
                <DataTable
                    :columns="errorColumns"
                    :rows="errorRows"
                    :most="IN_VIEW"
                    :loading="errors.isLoading.value && !errorRows.length"
                    :empty-text="t('admin.sync.noErrors')"
                >
                    <template #cell-severity="{ row }">
                        <StatusChip :tone="row.severity === 'critical' ? 'danger' : 'warning'" :label="row.severity === 'critical' ? t('admin.sync.severityCritical') : t('admin.sync.severityWarning')" />
                    </template>
                    <template #cell-occurred_at="{ row }">{{ formatDateTime(row.occurred_at, locale) }}</template>
                </DataTable>
            </UiCard>
        </template>
    </PageBody>
</template>

<style scoped>
/* Wide enough for an account name without stretching the header's action row. */
.account { width: auto; min-width: 180px; }
.chips { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.health { margin-block-start: var(--space-3); }
.hint { color: var(--text-muted, inherit); font-size: 0.85em; margin: 0; }
.controls { display: grid; gap: var(--space-2); margin-top: var(--space-2); }
.control { display: flex; align-items: center; gap: var(--space-3); flex-wrap: wrap; }
.progress { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: var(--space-3); margin: var(--space-3) 0 0; }
.progress dt { font-size: 0.8em; color: var(--text-muted, inherit); }
.progress dd { margin: var(--space-1) 0 0; font-variant-numeric: tabular-nums; }
.progress progress { width: 100%; }
/* A bar over a run with failures must not read as a finished one. */
.progress progress.failing { accent-color: var(--danger, #b42318); }
.progress dd.bad { color: var(--danger, #b42318); }
.warn { margin: var(--space-3) 0 0; color: var(--danger, #b42318); }
.evidence { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--space-2) var(--space-4); margin: var(--space-3) 0 0; }
.evidence dt { font-size: 0.8em; color: var(--text-muted, inherit); }
.evidence dd { margin: var(--space-1) 0 0; }
.evidence__wide { grid-column: 1 / -1; }
</style>
