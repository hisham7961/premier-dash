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
import { saidIn } from '../../lib/bilingual.js';
import { formatDateTime, formatList, formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';

const { t, tn, locale } = useI18n();

const { query, params, setPage, setPerPage, setFilter } = useListQuery({
    defaults: { per_page: 25, action: null, from: null, to: null },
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
    const families = [...new Set(actions.filter((a) => a.includes('.')).map((a) => a.split('.')[0]))];
    const byName = (a, b) => a.label.localeCompare(b.label, locale.value);

    return [
        { value: '', label: t('app.all') },
        ...families.map((f) => ({ value: `${f}.`, label: t('admin.audit.allOf', { family: t(`admin.audit.families.${f}`, {}, humanised(f)) }) })).sort(byName),
        ...actions.map((a) => ({ value: a, label: actionLabel(a) })).sort(byName),
    ];
});

/*
 * What the nightly reading of the whole log found. Before the first one there is nothing to say
 * about it, and the page says that: silence would read as a clean result.
 */
const check = computed(() => meta.value?.last_check ?? null);
const checkedAt = computed(() => (check.value ? formatDateTime(check.value.at, locale.value) : ''));
const checked = computed(() => {
    if (meta.value === null) return null;
    if (check.value === null) return t('admin.audit.neverChecked');

    return check.value.verdict === 'whole' ? tn('admin.audit.foundWhole', check.value.entries, { n: formatNumber(check.value.entries, { locale: locale.value }), at: checkedAt.value }) : null;
});

const COUNTED = { altered: 'altered', missing: 'missing', foreign: 'foreign', broken_seals: 'brokenSeals' };
const alarm = computed(() => {
    if (check.value === null || check.value.verdict === 'whole') return null;
    if (check.value.verdict !== 'changed') {
        return { tone: 'warning', title: t('admin.audit.cannotSay'), body: tn('admin.audit.unreadable', check.value.unreadable, { at: checkedAt.value }) };
    }

    const found = Object.entries(COUNTED).filter(([key]) => check.value[key] > 0).map(([key, name]) => tn(`admin.audit.found.${name}`, check.value[key]));
    if (check.value.cut_short) found.push(t('admin.audit.found.cutShort'));

    return {
        tone: 'danger',
        title: t('admin.audit.changed', { at: checkedAt.value }),
        body: `${formatList(found, locale.value)}. ${t('admin.audit.changedWhatNow')}`,
    };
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
const humanised = (key) => key.replace(/[._]/g, ' ').replace(/^./, (c) => c.toUpperCase());
const actionLabel = (action) => t(`admin.audit.actions.${action}`, {}, humanised(action));

function subjectLabel(subject) {
    const kind = String(subject.type ?? '');
    const name = saidIn(subject.called, locale.value)
        ?? t(`admin.audit.subjects.${kind}`, {}, kind.replace(/([a-z\d])([A-Z])/g, '$1 $2').replace(/^./, (c) => c.toUpperCase()));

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
        <PageHeader :title="t('admin.audit.title')" :subtitle="t('admin.audit.readOnly')" />

        <AlertBanner v-if="alarm" :tone="alarm.tone" :title="isolateFigures(alarm.title)" :body="isolateFigures(alarm.body)" />
        <p v-else-if="checked" class="checked">{{ isolateFigures(checked) }}</p>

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
                :state="state"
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
                <TablePager :meta="meta" :per-page-options="[25, 50, 100, 200]" @page="setPage" @per-page="setPerPage" />
            </template>
        </UiCard>
    </PageBody>
</template>

<style scoped>
.checked {
    margin: 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
.filters {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: var(--space-3);
    margin-top: var(--space-3);
}
.subject { font-size: var(--type-0); }
.muted { color: var(--text-subtle); }
.link {
    border: 0;
    background: transparent;
    color: var(--brand-ink);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    cursor: pointer;
    padding: var(--space-1) 0;
}
.detail {
    margin: var(--space-2) 0 0;
    padding: var(--space-3);
    border-radius: var(--corner-inner);
    background: var(--surface-sunken);
    font-size: var(--type-0);
    line-height: var(--leading-body);
    max-width: 420px;
    max-height: 220px;
    overflow: auto;
    white-space: pre-wrap;
    word-break: break-word;
    direction: ltr;
    text-align: left;
}
</style>
