<script setup>
/*
 * Exports.
 *
 * The file is produced on the server and fetched with the same bearer token as everything
 * else — the download link is not a public URL, so it is pulled with fetch and handed to
 * the browser as a blob rather than opened in a new tab, which would send no Authorization
 * header and get a 401.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiSelect from '../components/UiSelect.vue';
import UiInput from '../components/UiInput.vue';
import DataTable from '../components/DataTable.vue';
import StatusChip from '../components/StatusChip.vue';
import { exportsApi } from '../api/endpoints.js';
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
        label: t(`exports.reports.${report.key}`, {}, locale === 'ar' ? report.name_ar : report.name),
    })),
);

const formatOptions = computed(() =>
    (reports.value[0]?.formats ?? ['csv', 'xlsx', 'pdf']).map((key) => ({ value: key, label: key.toUpperCase() })),
);

const STATUS_TONES = { completed: 'positive', queued: 'info', running: 'info', failed: 'danger', expired: 'neutral' };

const columns = computed(() => [
    { key: 'report', label: t('exports.report') },
    { key: 'format', label: t('exports.format'), align: 'center' },
    { key: 'status', label: t('exports.status'), align: 'center' },
    { key: 'row_count', label: t('exports.rows'), align: 'end', numeric: true },
    { key: 'created_at', label: t('exports.requested'), nowrap: true },
    { key: 'actions', label: '', align: 'end' },
]);

async function generate() {
    if (!form.value.report) return;
    busy.value = true;
    try {
        await exportsApi.create({
            report: form.value.report,
            format: form.value.format,
            ...(form.value.from ? { from: form.value.from } : {}),
            ...(form.value.to ? { to: form.value.to } : {}),
        });
        ui.toast(t('exports.generating'), 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

/* Pull the file with the token, then hand the bytes to the browser. */
async function download(row) {
    const token = row.download_url?.split('/').pop();
    if (!token) return;
    downloading.value = row.id;
    try {
        const response = await api.raw(`/exports/download/${token}`);
        const blob = await response.blob();
        const disposition = response.headers.get('content-disposition') ?? '';
        const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
        const name = match ? decodeURIComponent(match[1]) : `${row.report}.${row.format}`;

        const url = URL.createObjectURL(blob);
        const anchor = document.createElement('a');
        anchor.href = url;
        anchor.download = name;
        document.body.appendChild(anchor);
        anchor.click();
        anchor.remove();
        URL.revokeObjectURL(url);
    } catch (cause) {
        ui.toast(cause.status === 410 ? t('exports.expired') : cause.message, 'danger');
        await load();
    } finally {
        downloading.value = null;
    }
}

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('exports.title')" :subtitle="tn('exports.retention', retentionHours)" />

        <UiCard :title="t('exports.newExport')">
            <div class="form">
                <UiField :label="t('exports.report')" required>
                    <UiSelect v-model="form.report" :options="reportOptions" :placeholder="t('exports.chooseReport')" />
                </UiField>
                <UiField :label="t('exports.format')" required>
                    <UiSelect v-model="form.format" :options="formatOptions" />
                </UiField>
                <UiField :label="t('filters.start')">
                    <UiInput v-model="form.from" type="date" />
                </UiField>
                <UiField :label="t('filters.end')">
                    <UiInput v-model="form.to" type="date" />
                </UiField>
                <div class="form__submit">
                    <UiButton variant="primary" :loading="busy" :disabled="!form.report" @click="generate">
                        {{ t('exports.generate') }}
                    </UiButton>
                </div>
            </div>
        </UiCard>

        <UiCard padded="false">
            <DataTable
                :columns="columns"
                :rows="recent"
                :loading="state === 'loading' && !recent.length"
                :error="blocked"
                :empty-text="t('exports.empty')"
                @retry="load"
            >
                <template #cell-report="{ row }">{{ t(`exports.reports.${row.report}`, {}, row.report) }}</template>
                <template #cell-format="{ row }">{{ row.format.toUpperCase() }}</template>
                <template #cell-status="{ row }">
                    <StatusChip :tone="STATUS_TONES[row.status] ?? 'neutral'" :label="t(`exports.${row.status}`, {}, row.status)" />
                </template>
                <template #cell-row_count="{ row }">{{ formatNumber(row.row_count, { locale }) }}</template>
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
                    <span v-else-if="row.error" class="error">{{ row.error }}</span>
                </template>
            </DataTable>
        </UiCard>
    </PageBody>
</template>

<style scoped>
.form {
    display: grid;
    gap: 14px;
    grid-template-columns: 1fr;
    align-items: end;
}
@media (min-width: 900px) {
    .form { grid-template-columns: 2fr 1fr 1fr 1fr auto; }
}
.form__submit { display: flex; }
.error { color: var(--danger-text); font-size: 12.5px; }
</style>
