<script setup>
/*
 * The audit log.
 *
 * Read-only on purpose — the API offers no edit or delete, and neither does this page. The
 * `changes` and `context` columns went through the redactor before they were stored, so what
 * is shown here holds no keys or tokens; it is still collapsed behind a disclosure because a
 * raw JSON blob in a table cell makes the rest of the row unreadable.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import TablePager from '../../components/TablePager.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime } from '../../lib/format.js';

const { t, locale } = useI18n();

const { query, params, setPage, setPerPage, setFilter } = useListQuery({
    defaults: { per_page: 50, action: null, from: null, to: null },
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => admin.auditLog(params(), signal));

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/*
 * The API accepts a trailing dot as a family filter ("auth." matches auth.login,
 * auth.logout and so on), so the family options are derived from the recorded actions.
 */
const actionOptions = computed(() => {
    const actions = meta.value?.actions ?? [];
    const families = [...new Set(actions.map((a) => a.split('.')[0]).filter(Boolean))].sort();
    return [
        { value: '', label: t('app.all') },
        ...families.map((f) => ({ value: `${f}.`, label: f })),
        ...actions.map((a) => ({ value: a, label: `· ${a}` })),
    ];
});

const columns = computed(() => [
    { key: 'created_at', label: t('admin.audit.when'), width: '180px', nowrap: true },
    { key: 'action', label: t('admin.audit.action') },
    { key: 'actor', label: t('admin.audit.actor') },
    { key: 'subject', label: t('admin.audit.subject') },
    { key: 'ip', label: t('admin.audit.ip'), mono: true, width: '140px' },
    { key: 'context', label: t('admin.audit.context') },
]);

const expanded = ref(new Set());

function toggle(id) {
    const next = new Set(expanded.value);
    next.has(id) ? next.delete(id) : next.add(id);
    expanded.value = next;
}

function detailOf(row) {
    const payload = {};
    if (row.changes && Object.keys(row.changes).length) payload.changes = row.changes;
    if (row.context && Object.keys(row.context).length) payload.context = row.context;
    return Object.keys(payload).length ? JSON.stringify(payload, null, 2) : null;
}

/*
 * `export.created` and `ReportExport` are how the code names things, not how a person reads
 * them. The chip shows the written name of the action in the reader's language, and keeps
 * the stored key in its tooltip, because someone reading an audit log may well need the
 * exact string. An action this app has not been taught a name for falls back to the key,
 * spaced out and capitalised, rather than to a missing-translation marker.
 */
function actionLabel(action) {
    const humanised = action
        .split('.')
        .map((part) => part.replace(/_/g, ' '))
        .join(' · ')
        .replace(/^./, (c) => c.toUpperCase());

    return t(`admin.audit.actions.${action}`, {}, humanised);
}

function subjectLabel(subject) {
    const name = String(subject.type ?? '')
        .replace(/([a-z\d])([A-Z])/g, '$1 $2')
        .replace(/^./, (c) => c.toUpperCase());

    return `${name} #${subject.id}`;
}

function actionTone(action) {
    if (action.startsWith('auth.')) return 'info';
    if (action.includes('delete') || action.includes('revoke') || action.includes('fail')) return 'danger';
    if (action.startsWith('odoo.') || action.startsWith('sync.')) return 'brand';
    return 'neutral';
}

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.audit.title')" />

        <AlertBanner tone="info" :body="t('admin.audit.readOnly')" />

        <UiCard>
            <template #header>
                <div class="filters">
                    <UiField :label="t('admin.audit.action')">
                        <UiSelect
                            :model-value="query.action ?? ''"
                            :options="actionOptions"
                            @update:model-value="setFilter('action', $event)"
                        />
                    </UiField>
                    <UiField :label="t('filters.start')">
                        <UiInput
                            :model-value="query.from ?? ''"
                            type="date"
                            @update:model-value="setFilter('from', $event)"
                        />
                    </UiField>
                    <UiField :label="t('filters.end')">
                        <UiInput
                            :model-value="query.to ?? ''"
                            type="date"
                            @update:model-value="setFilter('to', $event)"
                        />
                    </UiField>
                </div>
            </template>

            <DataTable
                :columns="columns"
                :rows="rows"
                :loading="state === 'loading' && !rows.length"
                :error="blocked"
                :empty-text="t('admin.audit.empty')"
                row-key="id"
                @retry="load"
            >
                <template #cell-created_at="{ row }">
                    <span class="datetime">{{ formatDateTime(row.created_at, locale) }}</span>
                </template>
                <template #cell-action="{ row }">
                    <StatusChip :tone="actionTone(row.action)" :label="actionLabel(row.action)" :title="row.action" />
                </template>
                <template #cell-actor="{ row }">
                    <span>{{ row.actor.name ?? row.actor.label ?? row.actor.type }}</span>
                </template>
                <template #cell-subject="{ row }">
                    <span v-if="row.subject" class="subject">{{ subjectLabel(row.subject) }}</span>
                    <span v-else class="muted">—</span>
                </template>
                <template #cell-ip="{ row }">
                    <span class="mono">{{ row.ip ?? '—' }}</span>
                </template>
                <template #cell-context="{ row }">
                    <template v-if="detailOf(row)">
                        <button type="button" class="link" @click="toggle(row.id)">
                            {{ expanded.has(row.id) ? t('app.close') : t('admin.audit.context') }}
                        </button>
                        <pre v-if="expanded.has(row.id)" class="detail mono">{{ detailOf(row) }}</pre>
                    </template>
                    <span v-else class="muted">—</span>
                </template>
            </DataTable>

            <template #footer>
                <TablePager :meta="meta" :per-page-options="[50, 100, 200]" @page="setPage" @per-page="setPerPage" />
            </template>
        </UiCard>
    </PageBody>
</template>

<style scoped>
.filters {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 12px;
    margin-top: 12px;
}
.subject { font-size: 12.5px; }
.muted { color: var(--text-subtle); }
.link {
    border: 0;
    background: transparent;
    color: var(--brand-600);
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    padding: 2px 0;
}
.detail {
    margin: 6px 0 0;
    padding: 10px;
    border-radius: 8px;
    background: var(--surface-sunken);
    font-size: 11.5px;
    line-height: 1.5;
    max-width: 420px;
    max-height: 220px;
    overflow: auto;
    white-space: pre-wrap;
    word-break: break-word;
    direction: ltr;
    text-align: left;
}
</style>
