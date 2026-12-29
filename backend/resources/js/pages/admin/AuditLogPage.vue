<script setup>
/*
 * The audit log: who did what and when, and whether the log itself is whole.
 *
 * That it was read through and found whole is what makes the rest worth reading, so it leads, and on the signal as soon as it
 * is not so. An act is a row under its written name, with who and when; what it was done to, from where and what changed
 * stand in its reading, beside the list.
 *
 * Read-only on purpose — the API offers no edit or delete, and neither does this page. The
 * `changes` and `context` columns went through the redactor before they were stored, so what
 * is shown here holds no keys or tokens; it is still collapsed behind a disclosure because a
 * raw JSON blob in a table cell makes the rest of the row unreadable.
 */
import { computed, onMounted, ref } from 'vue';
import FigureText from '../../components/ui/FigureText.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import FactList from '../../components/legal/FactList.vue';
import InSheet from '../../components/access/InSheet.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import RecordHead from '../../components/layout/RecordHead.vue';
import RowLine from '../../components/layout/RowLine.vue';
import SealedRope from '../../components/access/SealedRope.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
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

/** As the drawing says it: parted only where something was found to be changed, and open where nobody can say. */
const rope = computed(() => (alarm.value?.tone === 'danger' ? 'parted' : check.value?.verdict === 'whole' ? 'whole' : 'unknown'));

const chosen = ref(null);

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

const whoOf = (row) => row.actor.name ?? row.actor.label ?? row.actor.type;
/** Under the written name, everything the row holds of the act, the stored key with it: somebody reading a log may need the exact string. */
const factsOf = (row) => [
    { key: 'when', label: t('admin.audit.when'), value: formatDateTime(row.created_at, locale.value) },
    { key: 'who', label: t('admin.audit.actor'), value: whoOf(row) },
    { key: 'what', label: t('admin.audit.subject'), value: row.subject ? subjectLabel(row.subject) : null },
    { key: 'ip', label: t('admin.audit.ip'), value: row.ip, mono: true },
    { key: 'key', label: t('admin.audit.storedAs'), value: row.action, mono: true },
];

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.audit.title')" />

        <StateBlock v-if="blocked" :state="state" page @retry="load" />
        <template v-else>
            <div class="first">
                <Tile :title="alarm ? isolateFigures(alarm.title) : t('admin.audit.isWhole')" rank="lead" :wide="12">
                    <div class="whole">
                        <SealedRope :state="rope" class="whole__rope" />
                        <div>
                            <p v-if="alarm" class="tells" role="alert">{{ isolateFigures(alarm.body) }}</p>
                            <p v-else-if="checked" class="tells">{{ isolateFigures(checked) }}</p>
                            <StateBlock v-else state="loading" :rows="1" />
                            <p class="quiet">{{ t('admin.audit.readOnly') }}</p>
                        </div>
                    </div>
                </Tile>
                <Tile hue="petrol" :title="t('admin.audit.entries')" :wide="12">
                    <div class="held"><p class="held__many"><FigureText v-if="meta?.total !== undefined && meta?.total !== null" :value="meta.total" kind="count" /></p><p v-if="rows.length > 0" class="held__last"><span>{{ actionLabel(rows[0].action) }}</span><bdi>{{ formatDateTime(rows[0].created_at, locale) }}</bdi></p></div>
                </Tile>
            </div>

            <Sheet :title="t('admin.audit.entries')">
                <SheetPart>
                    <FilterBar>
                        <UiField :label="t('admin.audit.action')">
                            <UiSelect :model-value="query.action ?? ''" :options="actionOptions" @update:model-value="setFilter('action', $event)" />
                        </UiField>
                        <UiField :label="t('filters.start')">
                            <UiInput :model-value="query.from ?? ''" type="date" @update:model-value="setFilter('from', $event)" />
                        </UiField>
                        <UiField :label="t('filters.end')">
                            <UiInput :model-value="query.to ?? ''" type="date" @update:model-value="setFilter('to', $event)" />
                        </UiField>
                    </FilterBar>
                </SheetPart>
                <SheetPart flush>
                    <StateBlock v-if="state === 'loading' && !rows.length" state="loading" :rows="6" />
                    <InSheet v-else>
                    <ListAndReading v-model:chosen="chosen" :items="rows" :label="t('admin.audit.entries')" :name-of="(row) => actionLabel(row.action)">
                        <template #nothing><StateBlock state="empty" depth="line" :body="t('admin.audit.empty')" /></template>
                        <template #item="{ item: row }">
                            <RowLine :name="actionLabel(row.action)" :when="formatDateTime(row.created_at, locale)">
                                <template #under><bdi>{{ whoOf(row) }}</bdi></template>
                            </RowLine>
                        </template>
                        <template #reading="{ item: row }">
                            <RecordHead :level="3" :name="actionLabel(row.action)" />
                            <FactList class="facts" :facts="factsOf(row)" />
                            <template v-if="detailOf(row)">
                                <h4>{{ t('admin.audit.context') }}</h4>
                                <pre class="detail" dir="ltr">{{ detailOf(row) }}</pre>
                            </template>
                        </template>
                        <template #foot><TablePager :meta="meta" :per-page-options="[25, 50, 100, 200]" @page="setPage" @per-page="setPerPage" /></template>
                    </ListAndReading>
                    </InSheet>
                </SheetPart>
            </Sheet>
        </template>
    </PageBody>
</template>

<style scoped>
.first { display: grid; gap: var(--space-2); }
@media (min-width: 1000px) { .first { grid-template-columns: minmax(0, 8fr) minmax(0, 4fr); } .first > :deep(*) { grid-column: auto; } }
.whole { display: grid; align-content: space-between; gap: var(--space-5); block-size: 100%; }
.held { display: grid; align-content: space-between; gap: var(--space-5); block-size: 100%; }
.held__many { margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.held__last { display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-1); }
.tells { margin: 0; max-width: 60rem; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); }
.quiet { margin: var(--space-1) 0 0; font-size: var(--type-1); opacity: 0.8; }
.facts { margin-block-start: var(--space-4); }
h4 { margin: var(--space-5) 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.detail { margin: 0; font-family: var(--font-mono); font-size: var(--type-0); line-height: var(--leading-body); white-space: pre-wrap; overflow-wrap: anywhere; color: var(--text-2); }
</style>
