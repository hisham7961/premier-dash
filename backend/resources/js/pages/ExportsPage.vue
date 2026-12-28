<script setup>
/*
 * Exports.
 *
 * The file is produced on the server and fetched with the same bearer token as everything
 * else — the download link is not a public URL, so it is pulled with fetch and handed to
 * the browser as a blob rather than opened in a new tab, which would send no Authorization
 * header and get a 401.
 *
 * A long report is not produced inside the request that asked for it: the server answers 202
 * with a row in `queued`, a worker builds it, and this page watches. So while anything is in
 * flight the list refreshes itself, each running row shows how many rows have been written,
 * and the reader can stop one — which is recorded and honoured at the next block of rows,
 * never pretended to be instant.
 */
import { computed, onMounted, onUnmounted, ref, watch as follow } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiSelect from '../components/UiSelect.vue';
import UiInput from '../components/UiInput.vue';
import DataTable from '../components/DataTable.vue';
import StatusChip from '../components/StatusChip.vue';
import { isolateFigures } from '../components/figureText.js';
import { exportsApi } from '../api/endpoints.js';
import { inLocale } from '../lib/bilingual.js';
import { saveResponse, tokenOf } from '../lib/download.js';
import { api } from '../api/client.js';
import { useResource } from '../composables/useResource.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { formatDateTime, formatNumber } from '../lib/format.js';

const ui = useUiStore();
const { t, tn, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => exportsApi.index());

const reports = computed(() => data.value?.data?.reports ?? []);
const recent = computed(() => data.value?.data?.recent ?? []);
// Stated in hours, as the server states it. Rounded to days it read "kept for 2 days" —
// ungrammatical in Arabic at two, and a 12-hour retention would have read "1 days".
const retentionHours = computed(() => data.value?.meta?.retention_hours ?? 48);

const form = ref({ report: '', format: 'xlsx', from: '', to: '' });
const busy = ref(false);
const downloading = ref(null);

const reportOptions = computed(() =>
    reports.value.map((report) => ({
        value: report.key,
        label: inLocale(report, 'name', locale.value),
    })),
);

const chosen = computed(() => reports.value.find((report) => report.key === form.value.report) ?? null);
/** A statement is of a period. A list of orders with no dates is all of them. */
const needsDates = computed(() => chosen.value?.needs_period === true);
/** Why this one cannot be made now: what it reads is not here, or it takes a permission the reader lacks. */
const whyNot = computed(() => (chosen.value?.available === false ? inLocale(chosen.value, 'unavailable_reason', locale.value) : null));
const ready = computed(() => Boolean(chosen.value) && chosen.value.available !== false && (!needsDates.value || Boolean(form.value.from && form.value.to)));

/** A statement or a return comes in formats a list of orders does not. */
const formats = computed(() => chosen.value?.formats ?? ['csv', 'xlsx', 'pdf']);
const formatOptions = computed(() => formats.value.map((key) => ({ value: key, label: key.toUpperCase() })));

follow(formats, (offered) => {
    if (!offered.includes(form.value.format)) form.value.format = offered[0];
});

/** Said under the name where the file is something other than a report for the team. */
const kindOf = (row) => (row.artifact_class === 'management_report' ? null : inLocale(row, 'artifact_class_label', locale.value));

const STATUS_TONES = {
    completed: 'positive',
    queued: 'info',
    running: 'info',
    failed: 'danger',
    cancelled: 'neutral',
    expired: 'neutral',
};

const IN_FLIGHT = ['queued', 'running'];
const watching = ref(null);
const cancelling = ref(null);

/* Refresh while a worker is still building something, and stop as soon as nothing is. */
function watch() {
    if (watching.value) return;
    watching.value = window.setInterval(async () => {
        if (!recent.value.some((row) => IN_FLIGHT.includes(row.status))) {
            window.clearInterval(watching.value);
            watching.value = null;
            return;
        }
        await load();
    }, 2500);
}

async function cancel(row) {
    cancelling.value = row.id;
    try {
        await exportsApi.cancel(row.id);
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        cancelling.value = null;
    }
}

onUnmounted(() => {
    if (watching.value) window.clearInterval(watching.value);
});

const columns = computed(() => [
    { key: 'report', label: t('exports.report') },
    { key: 'format', label: t('exports.format'), align: 'center' },
    { key: 'status', label: t('exports.status'), align: 'center' },
    { key: 'row_count', label: t('exports.rows'), align: 'end', numeric: true },
    { key: 'created_at', label: t('exports.requested'), nowrap: true },
    { key: 'actions', label: '', align: 'end' },
]);

async function generate() {
    if (!ready.value) return;
    busy.value = true;
    try {
        const created = await exportsApi.create({
            report: form.value.report,
            format: form.value.format,
            ...(form.value.from ? { from: form.value.from } : {}),
            ...(form.value.to ? { to: form.value.to } : {}),
        });
        const queued = IN_FLIGHT.includes(created?.data?.status);
        ui.toast(queued ? t('exports.queuedNote') : t('exports.generating'), 'success');
        await load();
        if (queued) watch();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

/* Pull the file with the token, then hand the bytes to the browser. */
async function download(row) {
    const token = tokenOf(row.download_url);
    if (!token) return;
    downloading.value = row.id;
    try {
        await saveResponse(await api.raw(`/exports/download/${token}`), `${row.report}.${row.format}`);
    } catch (cause) {
        ui.toast(cause.status === 410 ? t('exports.expired') : t(`exports.revoked_${cause.payload?.error}`, {}, cause.message), 'danger');
        await load();
    } finally {
        downloading.value = null;
    }
}

onMounted(async () => {
    await load();
    // A report queued in another tab, or before this page was opened, is still being built.
    if (recent.value.some((row) => IN_FLIGHT.includes(row.status))) watch();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('exports.title')" :subtitle="tn('exports.retention', retentionHours)" />

        <UiCard :title="t('exports.newExport')">
            <div class="form">
                <UiField :label="t('exports.report')" for-id="export-report" required>
                    <UiSelect id="export-report" v-model="form.report" :options="reportOptions" :placeholder="t('exports.chooseReport')" />
                </UiField>
                <UiField :label="t('exports.format')" for-id="export-format" required>
                    <UiSelect id="export-format" v-model="form.format" :options="formatOptions" />
                </UiField>
                <UiField :label="t('filters.start')" for-id="export-from" :required="needsDates">
                    <UiInput id="export-from" v-model="form.from" type="date" />
                </UiField>
                <UiField :label="t('filters.end')" for-id="export-to" :required="needsDates">
                    <UiInput id="export-to" v-model="form.to" type="date" />
                </UiField>
                <p v-if="whyNot" class="form__why">{{ whyNot }}</p>
                <div class="form__submit">
                    <UiButton variant="primary" :loading="busy" :disabled="!ready" @click="generate">
                        {{ t('exports.generate') }}
                    </UiButton>
                </div>
            </div>
        </UiCard>

        <UiCard :padded="false">
            <DataTable
                :columns="columns"
                :rows="recent"
                :loading="state === 'loading' && !recent.length"
                :state="state"
                :empty-text="t('exports.empty')"
                @retry="load"
            >
                <template #cell-report="{ row }">
                    <bdi>{{ inLocale(row, 'name', locale) }}</bdi>
                    <span v-if="kindOf(row)" class="kind">{{ kindOf(row) }}</span>
                    <span v-if="row.held" class="kind">{{ t('exports.held') }}</span>
                </template>
                <template #cell-format="{ row }">{{ row.format.toUpperCase() }}</template>
                <template #cell-status="{ row }">
                    <StatusChip :tone="STATUS_TONES[row.status] ?? 'neutral'" :label="t(`exports.${row.status}`, {}, row.status)" />
                </template>
                <!--
                    A running report has no row count yet, and a spinner says nothing about
                    whether it is moving. What it has is how far it has got, which is the
                    figure worth showing in the column where the total will land.
                -->
                <template #cell-row_count="{ row }">
                    <span v-if="row.row_count !== null">{{ formatNumber(row.row_count, { locale }) }}</span>
                    <bdi v-else-if="row.progress_rows" class="muted figures">
                        {{ t('exports.progressRows', { n: formatNumber(row.progress_rows, { locale }) }) }}
                    </bdi>
                </template>
                <template #cell-created_at="{ row }">{{ formatDateTime(row.created_at, locale) }}</template>
                <template #cell-actions="{ row }">
                    <UiButton
                        v-if="row.download_url"
                        size="sm"
                        :loading="downloading === row.id"
                        @click.stop="download(row)"
                    >
                        {{ t('exports.download') }}
                    </UiButton>
                    <UiButton
                        v-else-if="['queued', 'running'].includes(row.status) && !row.cancel_requested"
                        size="sm"
                        variant="ghost"
                        :loading="cancelling === row.id"
                        @click.stop="cancel(row)"
                    >
                        {{ t('exports.cancel') }}
                    </UiButton>
                    <span v-else-if="row.cancel_requested && ['queued', 'running'].includes(row.status)" class="muted">
                        {{ t('exports.cancelRequested') }}
                    </span>
                    <span v-else-if="row.error" class="error">{{ isolateFigures(inLocale(row, 'error', locale)) }}</span>
                    <!--
                        The row stays — the owner ran it, and that is history — but the file
                        is no longer theirs to fetch. Saying which of the two reasons it is
                        beats an empty cell that reads as a bug.
                    -->
                    <span v-else-if="row.revoked" class="muted">
                        {{ t(`exports.revoked_${row.revoked}`) }}
                    </span>
                </template>
            </DataTable>
        </UiCard>
    </PageBody>
</template>

<style scoped>
.form {
    display: grid;
    gap: var(--space-3);
    grid-template-columns: 1fr;
    align-items: end;
}
@media (min-width: 900px) {
    .form { grid-template-columns: 2fr 1fr 1fr 1fr auto; }
}
.form__submit { display: flex; }
.form__why { grid-column: 1 / -1; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.error { color: var(--danger-text); font-size: var(--type-0); }
.kind { display: block; font-size: var(--type-0); font-weight: 400; color: var(--text-muted); }
/* The secondary sentences in the actions and rows columns: a revoked file, a stop that will
   be honoured shortly, a count still climbing. The class was already being used here and had
   never been defined, so all of it rendered at body weight and colour. */
.muted { color: var(--text-muted); font-size: var(--type-0); font-variant-numeric: tabular-nums; }
</style>
