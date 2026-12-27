<script setup>
/*
 * The fault explorer — V4-OPS.
 *
 * The owner asked to see what is breaking. This reads THIS platform's own store rather than a
 * provider's API, so it answers when monitoring is off, was never configured, or the fault predates
 * it. What it shows is a shape rather than a record: the capturer scrubbed identifiers, figures,
 * hostnames and names before storing, so there is nothing here to withhold a second time.
 *
 * ## Two counts above the list, and they answer different questions
 *
 * "Open" is how much is broken. "Regressed" is how much was declared fixed and came back — a group
 * resolved on Monday and last seen on Thursday. The second is the number that matters, because a
 * fault nobody is being told about is worse than one on a list, and the interface going quiet is
 * exactly how that happens. Both are computed over the whole store, not over this page: "is
 * anything broken right now" is not a question about the first fifty rows.
 *
 * ## Why the state filter opens where it does
 *
 * On the open-ish set, which is the server's default. An explorer that opened on every fault ever
 * recorded would be a list whose first screen is last year, and the owner would stop opening it.
 *
 * ## Ignoring asks for a reason before it sends
 *
 * The server refuses `ignored` without one — it is the one move that silences something nobody has
 * fixed. The screen asks first rather than discovering the refusal, because a 422 on the one
 * destructive action in a screen is a worse way to learn a rule than being asked.
 */
import { computed, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiButton from '../../components/UiButton.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import StateBlock from '../../components/StateBlock.vue';
import LegalWorkHealth from '../../components/legal/work/LegalWorkHealth.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { formatDateTime, formatNumber } from '../../lib/format.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();

const mayTriage = computed(() => auth.can('admin.triage_errors'));

/*
 * Tabular digits in the template too, so a count that changes on refresh does not shift the column
 * under the reader's eye.
 */
const count = (value) => formatNumber(value ?? 0, { locale: locale.value });

const filters = ref({ state: 'open_ish', surface: '', search: '' });

const { data, state, load, blocked } = useResource((signal) => admin.platformErrors({
    state: filters.value.state,
    surface: filters.value.surface || undefined,
    search: filters.value.search || undefined,
}, signal));

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

function setFilter(key, value) {
    filters.value = { ...filters.value, [key]: value };
    load();
}

/*
 * `open_ish` is the server's own name for "open or acknowledged", and it is first because it is
 * where the screen opens. `any` is last and deliberately not the default.
 */
const stateOptions = computed(() => [
    { value: 'open_ish', label: t('admin.errors.states.open_ish') },
    ...(meta.value?.states ?? []).map((s) => ({ value: s, label: t(`admin.errors.states.${s}`) })),
    { value: 'any', label: t('admin.errors.states.any') },
]);

const surfaceOptions = computed(() => [
    { value: '', label: t('app.all') },
    ...(meta.value?.surfaces ?? []).map((s) => ({ value: s, label: t(`admin.errors.surfaces.${s}`) })),
]);

const columns = computed(() => [
    { key: 'last_seen_at', label: t('admin.errors.lastSeen'), width: '170px', nowrap: true },
    { key: 'title', label: t('admin.errors.fault') },
    { key: 'surface', label: t('admin.errors.surface'), width: '110px' },
    { key: 'occurrences', label: t('admin.errors.occurrences'), width: '150px', align: 'end' },
    { key: 'state', label: t('admin.errors.state'), width: '190px' },
    { key: 'act', label: '', width: '220px' },
]);

/*
 * A state is a word AND a tone, never a tone alone: somebody colour-blind, or reading a printed
 * export, has to get the same answer. `regressed` is not one of the stored states — it is the
 * derived one, and it outranks the state it sits on, because a group that reads "resolved" while
 * still breaking a screen is the one thing this list exists to stop.
 */
function stateTone(row) {
    if (row.is_regressed) return 'danger';
    return { open: 'danger', acknowledged: 'warning', resolved: 'positive', ignored: 'neutral' }[row.state] ?? 'neutral';
}

function stateLabel(row) {
    return row.is_regressed ? t('admin.errors.states.regressed') : t(`admin.errors.states.${row.state}`);
}

// ── Opening one fault ─────────────────────────────────────────────────────────────────────────

const openGroup = ref(null);
const detail = ref(null);
const detailState = ref('idle');

async function openFault(row) {
    openGroup.value = row.id;
    detail.value = null;
    detailState.value = 'loading';

    try {
        const response = await admin.platformError(row.id);
        detail.value = response?.data ?? null;
        detailState.value = 'ready';
    } catch {
        detailState.value = 'error';
    }
}

function closeFault() {
    openGroup.value = null;
    detail.value = null;
    detailState.value = 'idle';
}

// ── Triage ────────────────────────────────────────────────────────────────────────────────────

const moving = ref(null);
const note = ref('');
const problem = ref(null);

/** The states a fault can be moved to from where it is, with the one it already holds left out. */
function movesFor(row) {
    return (meta.value?.states ?? []).filter((s) => s !== row.state);
}

async function move(row, nextState) {
    problem.value = null;

    /*
     * Asked for, not discovered. The server refuses `ignored` without a reason and the screen would
     * otherwise learn that by 422 — on the one action in this screen that silences a live fault.
     */
    if (nextState === 'ignored' && !note.value.trim()) {
        problem.value = 'ignoring_needs_a_reason';
        return;
    }

    moving.value = `${row.id}:${nextState}`;

    try {
        await admin.triagePlatformError(row.id, {
            state: nextState,
            note: note.value.trim() || null,
        });
        note.value = '';
        await load();
        if (openGroup.value === row.id) await openFault(row);
    } catch (error) {
        problem.value = error?.payload?.problems?.[0] ?? 'request_failed';
    } finally {
        moving.value = null;
    }
}
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.errors.title')" :subtitle="t('admin.errors.subtitle')" />

        <StateBlock v-if="blocked" :state="state" @retry="load" />

        <template v-else>
            <!--
                The two counts, side by side and not in a grid of identical tiles: they are the
                screen's question, and "came back" is the one somebody has to act on tonight.
            -->
            <div class="counts">
                <div class="count">
                    <span class="count__value">{{ count(meta?.open_total) }}</span>
                    <span class="count__label">{{ t('admin.errors.openTotal') }}</span>
                </div>
                <div class="count" :class="{ 'count--bad': (meta?.regressed_total ?? 0) > 0 }">
                    <span class="count__value">{{ count(meta?.regressed_total) }}</span>
                    <span class="count__label">{{ t('admin.errors.regressedTotal') }}</span>
                </div>
            </div>

            <AlertBanner tone="info" :body="locale === 'ar' ? meta?.note_ar : meta?.note" />

            <AlertBanner
                v-if="problem"
                tone="danger"
                :body="t(`admin.errors.problems.${problem}`, {}, t('admin.errors.problems.request_failed'))"
            />

            <UiCard>
                <template #header>
                    <div class="filters">
                        <UiField :label="t('admin.errors.state')">
                            <UiSelect
                                :model-value="filters.state"
                                :options="stateOptions"
                                @update:model-value="setFilter('state', $event)"
                            />
                        </UiField>
                        <UiField :label="t('admin.errors.surface')">
                            <UiSelect
                                :model-value="filters.surface"
                                :options="surfaceOptions"
                                @update:model-value="setFilter('surface', $event)"
                            />
                        </UiField>
                        <UiField :label="t('admin.errors.search')">
                            <UiInput
                                :model-value="filters.search"
                                :placeholder="t('admin.errors.searchHint')"
                                @update:model-value="setFilter('search', $event)"
                            />
                        </UiField>
                    </div>
                </template>

                <DataTable
                    :columns="columns"
                    :rows="rows"
                    :loading="state === 'loading' && !rows.length"
                    :state="state"
                    :empty-text="t('admin.errors.empty')"
                    row-key="id"
                    @retry="load"
                >
                    <template #cell-last_seen_at="{ row }">
                        <span class="datetime">{{ formatDateTime(row.last_seen_at, locale) }}</span>
                    </template>

                    <template #cell-title="{ row }">
                        <button type="button" class="fault" @click="openFault(row)">
                            <span class="fault__title">{{ row.title }}</span>
                            <span v-if="row.top_frame" class="fault__frame mono">{{ row.top_frame }}</span>
                        </button>
                    </template>

                    <template #cell-surface="{ row }">
                        <StatusChip tone="neutral" :label="t(`admin.errors.surfaces.${row.surface}`)" />
                    </template>

                    <!--
                        Both numbers, because forty occurrences by one person and forty by forty
                        people are different problems with the same count — and the second needs
                        somebody tonight.
                    -->
                    <template #cell-occurrences="{ row }">
                        <span class="occurrences">
                            <span class="tabular">{{ count(row.occurrences) }}</span>
                            <span
                                class="tabular"
                                :class="{ 'occurrences--widespread': row.is_widespread }"
                            >{{ tn('admin.errors.people', Number(row.affected_users), { count: count(row.affected_users) }) }}</span>
                        </span>
                    </template>

                    <template #cell-state="{ row }">
                        <StatusChip :tone="stateTone(row)" :label="stateLabel(row)" />
                        <div v-if="row.state_changed_by" class="muted small">
                            {{ row.state_changed_by }}
                        </div>
                    </template>

                    <template #cell-act="{ row }">
                        <div v-if="mayTriage" class="moves">
                            <UiButton
                                v-for="next in movesFor(row)"
                                :key="next"
                                size="sm"
                                :variant="next === 'ignored' ? 'ghost' : 'secondary'"
                                :loading="moving === `${row.id}:${next}`"
                                @click="move(row, next)"
                            >
                                {{ t(`admin.errors.moves.${next}`) }}
                            </UiButton>
                        </div>
                        <span v-else class="muted small">{{ t('admin.errors.readOnly') }}</span>
                    </template>
                </DataTable>

                <template v-if="mayTriage" #footer>
                    <UiField :label="t('admin.errors.note')" :hint="t('admin.errors.noteHint')">
                        <UiInput
                            :model-value="note"
                            :placeholder="t('admin.errors.notePlaceholder')"
                            @update:model-value="note = $event"
                        />
                    </UiField>
                </template>
            </UiCard>

            <!-- One fault, opened. -->
            <UiCard v-if="openGroup !== null">
                <template #header>
                    <div class="detail__head">
                        <h2>{{ detail?.title ?? t('admin.errors.loadingFault') }}</h2>
                        <UiButton size="sm" variant="ghost" @click="closeFault">{{ t('app.close') }}</UiButton>
                    </div>
                </template>

                <StateBlock v-if="detailState === 'error'" state="error" @retry="openFault({ id: openGroup })" />

                <div v-else-if="detailState === 'loading'" class="muted">{{ t('app.loading') }}</div>

                <div v-else-if="detail" class="detail">
                    <dl class="facts">
                        <div><dt>{{ t('admin.errors.kind') }}</dt><dd class="mono">{{ detail.kind }}</dd></div>
                        <div><dt>{{ t('admin.errors.firstSeen') }}</dt><dd>{{ formatDateTime(detail.first_seen_at, locale) }}</dd></div>
                        <div><dt>{{ t('admin.errors.lastSeen') }}</dt><dd>{{ formatDateTime(detail.last_seen_at, locale) }}</dd></div>
                        <div v-if="detail.first_seen_release">
                            <dt>{{ t('admin.errors.firstRelease') }}</dt><dd class="mono">{{ detail.first_seen_release }}</dd>
                        </div>
                        <div v-if="detail.last_seen_release">
                            <dt>{{ t('admin.errors.lastRelease') }}</dt><dd class="mono">{{ detail.last_seen_release }}</dd>
                        </div>
                        <div v-if="detail.state_note">
                            <dt>{{ t('admin.errors.stateNote') }}</dt><dd>{{ detail.state_note }}</dd>
                        </div>
                    </dl>

                    <h3>{{ t('admin.errors.occurrencesHeading', { count: detail.occurrences_shown }) }}</h3>

                    <ul class="events">
                        <li v-for="event in detail.events" :key="event.id" class="event">
                            <div class="event__when">{{ formatDateTime(event.occurred_at, locale) }}</div>
                            <div class="event__where">
                                <span v-if="event.method" class="mono">{{ event.method }}</span>
                                <span v-if="event.route" class="mono">{{ event.route }}</span>
                                <span v-if="event.status" class="tabular">{{ event.status }}</span>
                            </div>
                            <!--
                                Who hit it. Shown INSIDE the platform because it is the difference
                                between a mystery and "ask them what they were doing" — and a
                                different decision from sending the name outside, which has its own
                                switch on the services screen and is off by default.
                            -->
                            <div v-if="event.user || event.company" class="event__who">
                                <span v-if="event.user">{{ event.user }}</span>
                                <span v-if="event.company" class="muted">{{ event.company }}</span>
                            </div>
                            <ol v-if="event.trace?.length" class="trace">
                                <li v-for="(frame, i) in event.trace" :key="i" class="mono">{{ frame }}</li>
                            </ol>
                        </li>
                    </ul>
                </div>
            </UiCard>

            <LegalWorkHealth />
        </template>
    </PageBody>
</template>

<style scoped>
.counts {
    display: flex;
    gap: var(--space-5);
    padding-block: var(--space-2);
}

.count {
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
}

.count__value {
    font-size: var(--type-5);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
    line-height: var(--leading-tight);
}

.count--bad .count__value {
    color: var(--danger-text);
}

.count__label {
    font-size: var(--type-1);
    color: var(--text-subtle);
}

.filters {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: var(--space-3);
}

.fault {
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
    align-items: flex-start;
    background: none;
    border: 0;
    padding: 0;
    text-align: start;
    cursor: pointer;
    color: inherit;
    font: inherit;
}

.fault:hover .fault__title,
.fault:focus-visible .fault__title {
    text-decoration: underline;
}

.fault__frame {
    font-size: var(--type-0);
    color: var(--text-subtle);
}

.occurrences {
    display: inline-flex;
    gap: var(--space-2);
    align-items: baseline;
    justify-content: flex-end;
}

.occurrences--widespread {
    color: var(--warning-text);
    font-weight: 500;
}

.tabular {
    font-variant-numeric: tabular-nums;
}

.moves {
    display: flex;
    gap: var(--space-2);
    flex-wrap: wrap;
}

.detail__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-3);
}

.facts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: var(--space-3);
    margin: 0 0 var(--space-4);
}

.facts dt {
    font-size: var(--type-0);
    color: var(--text-subtle);
}

.facts dd {
    margin: var(--space-1) 0 0;
}

.events {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
}

.event {
    border-inline-start: 2px solid var(--border);
    padding-inline-start: var(--space-3);
    padding-block: var(--space-1);
}

.event__when {
    font-size: var(--type-1);
    font-weight: 500;
}

.event__where,
.event__who {
    display: flex;
    gap: var(--space-2);
    font-size: var(--type-1);
    color: var(--text-subtle);
    flex-wrap: wrap;
}

.trace {
    margin: var(--space-2) 0 0;
    padding-inline-start: var(--space-4);
    font-size: var(--type-0);
    color: var(--text-subtle);
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
}

.mono {
    font-family: var(--font-mono);
    /* An identifier reads left-to-right even inside an Arabic layout. */
    direction: ltr;
    unicode-bidi: isolate;
}

.muted {
    color: var(--text-subtle);
}

.small {
    font-size: var(--type-0);
}

.datetime {
    font-variant-numeric: tabular-nums;
}
</style>
