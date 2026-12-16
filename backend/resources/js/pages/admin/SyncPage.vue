<script setup>
/*
 * Synchronisation health.
 *
 * A step is "stale" after three times its own interval without a success — the API decides
 * that, not this page, so the mobile app and the dashboard agree on what behind means.
 * Running a sync queues a job; the button does not pretend the work finished.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiButton from '../../components/UiButton.vue';
import DataTable from '../../components/DataTable.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import StateBlock from '../../components/StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime, formatAge, formatNumber, formatList } from '../../lib/format.js';

const auth = useAuthStore();
const ui = useUiStore();
const { t, tn, locale } = useI18n();

const status = useResource(() => admin.syncStatus());
const errors = useResource(() => admin.syncErrors({ per_page: 50 }));

const payload = computed(() => status.data.value?.data ?? null);
const meta = computed(() => status.data.value?.meta ?? null);
const steps = computed(() => payload.value?.steps ?? []);
const jobs = computed(() => payload.value?.recent_jobs ?? []);
const errorRows = computed(() => errors.data.value?.data ?? []);

const running = ref(false);
const failedSteps = computed(() => meta.value?.failed_steps ?? []);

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

const stepColumns = computed(() => [
    { key: 'step_key', label: t('admin.sync.step') },
    { key: 'state', label: t('admin.sync.state'), align: 'center' },
    { key: 'last_success_at', label: t('admin.sync.lastSuccess'), nowrap: true },
    { key: 'total_records', label: t('admin.sync.records'), align: 'end', numeric: true },
    { key: 'consecutive_failures', label: t('admin.sync.errors'), align: 'end', numeric: true },
]);

const jobColumns = computed(() => [
    { key: 'step_key', label: t('admin.sync.step') },
    { key: 'status', label: t('admin.sync.state'), align: 'center' },
    { key: 'started_at', label: t('admin.sync.lastRun'), nowrap: true },
    { key: 'records_written', label: t('admin.sync.records'), align: 'end', numeric: true },
    { key: 'duration_ms', label: t('admin.sync.durationMs'), align: 'end', numeric: true },
]);

const errorColumns = computed(() => [
    { key: 'model', label: t('admin.sync.step'), mono: true },
    { key: 'severity', label: t('admin.sync.state'), align: 'center' },
    { key: 'message', label: t('admin.audit.context') },
    { key: 'occurred_at', label: t('admin.audit.when'), nowrap: true },
]);

async function runNow() {
    running.value = true;
    try {
        await admin.runSync({ mode: 'incremental' });
        ui.toast(t('admin.sync.running'), 'success');
        await status.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        running.value = false;
    }
}

/* Re-runs only the data sets whose last run failed or stopped part-way. What already
   imported is kept; a checkpoint moves only when its data set succeeds. */
async function retryFailed() {
    running.value = true;
    try {
        await admin.runSync({ failed_only: true });
        ui.toast(t('admin.sync.retryQueued', { n: failedSteps.value.length }), 'success');
        await status.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        running.value = false;
    }
}

/* The endpoint takes explicit ids, not a blanket "all" — resolving an error is a judgement
   about a specific failure, and this sends exactly the ones on screen. */
async function resolveVisible() {
    const ids = errorRows.value.map((row) => row.id);
    if (!ids.length) return;
    try {
        await admin.resolveSyncErrors({ ids });
        await errors.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

onMounted(() => {
    status.load();
    errors.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.sync.title')" :subtitle="staleAfter">
            <template #actions>
                <UiButton v-if="auth.can('admin.run_sync') && failedSteps.length" size="sm" :loading="running" @click="retryFailed">
                    {{ t('admin.sync.retryFailed', { n: failedSteps.length }) }}
                </UiButton>
                <UiButton v-if="auth.can('admin.run_sync')" variant="primary" size="sm" :loading="running" @click="runNow">
                    {{ t('admin.sync.runNow') }}
                </UiButton>
            </template>
        </PageHeader>

        <StateBlock v-if="status.blocked.value" :state="status.state.value" @retry="status.load" />
        <StateBlock v-else-if="!payload" state="loading" :rows="5" />

        <template v-else>
            <AlertBanner
                v-if="payload.connection?.is_demo"
                tone="warning"
                icon="D"
                :title="t('freshness.demo')"
                :body="t('freshness.demoBody')"
            />
            <AlertBanner
                v-if="meta?.overall !== 'healthy'"
                tone="warning"
                icon="!"
                :title="t('admin.sync.stale')"
                :body="formatList((meta?.stale_steps ?? []).map(stepName), locale)"
            />

            <UiCard :title="payload.connection?.name">
                <div class="chips">
                    <StatusChip :tone="STATE_TONES[payload.connection?.health_state] ?? 'neutral'" :label="payload.connection?.health_state ? t(`admin.odoo.health.${payload.connection.health_state}`, {}, payload.connection.health_state) : '—'" />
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
                </div>
            </UiCard>

            <UiCard :title="t('admin.sync.step')" padded="false">
                <DataTable :columns="stepColumns" :rows="steps" row-key="step_key">
                    <template #cell-step_key="{ row }">
                        <span :title="row.step_key">{{ stepName(row.step_key) }}</span>
                    </template>
                    <template #cell-state="{ row }">
                        <StatusChip :tone="STATE_TONES[row.state] ?? 'neutral'" :label="t(`admin.sync.${row.state}`, {}, row.state)" />
                    </template>
                    <template #cell-last_success_at="{ row }">
                        <span :title="formatDateTime(row.last_success_at, locale)">
                            {{ formatAge(row.seconds_since_success, tn) }}
                        </span>
                    </template>
                    <template #cell-total_records="{ row }">{{ formatNumber(row.total_records, { locale }) }}</template>
                </DataTable>
            </UiCard>

            <UiCard :title="t('admin.sync.lastRun')" padded="false">
                <DataTable :columns="jobColumns" :rows="jobs">
                    <template #cell-step_key="{ row }">
                        <span :title="row.step_key">{{ stepName(row.step_key) }}</span>
                    </template>
                    <template #cell-status="{ row }">
                        <StatusChip :tone="JOB_TONES[row.status] ?? 'neutral'" :label="t(`admin.sync.job${row.status.charAt(0).toUpperCase()}${row.status.slice(1)}`, {}, row.status)" />
                    </template>
                    <template #cell-started_at="{ row }">{{ formatDateTime(row.started_at, locale) }}</template>
                    <template #cell-records_written="{ row }">{{ formatNumber(row.records_written, { locale }) }}</template>
                    <template #cell-duration_ms="{ row }">{{ formatNumber(row.duration_ms, { locale }) }}</template>
                </DataTable>
            </UiCard>

            <UiCard :title="t('admin.sync.errors')" padded="false">
                <template #actions>
                    <UiButton v-if="errorRows.length" size="sm" @click="resolveVisible">{{ t('admin.sync.resolve') }}</UiButton>
                </template>
                <DataTable
                    :columns="errorColumns"
                    :rows="errorRows"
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
.chips { display: flex; flex-wrap: wrap; gap: 8px; }
</style>
