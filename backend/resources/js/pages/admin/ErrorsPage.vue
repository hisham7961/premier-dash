<script setup>
/*
 * The fault explorer: what is broken now, and what was declared fixed and came back.
 *
 * The list and the reading of one fault stand side by side, so that a fault is read, judged and moved without the list being
 * lost. A fault that came back stands before the others and says so. What can be done with a fault stands in its reading,
 * with the reason beside the buttons, because the one that silences it needs one.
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
import FilterBar from '../../components/legal/FilterBar.vue';
import FactList from '../../components/legal/FactList.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import InSheet from '../../components/access/InSheet.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import RecordHead from '../../components/layout/RecordHead.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Sheet from '../../components/layout/Sheet.vue';
import Tile from '../../components/layout/Tile.vue';
import RowLine from '../../components/layout/RowLine.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiButton from '../../components/UiButton.vue';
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
}, signal), { immediate: true });

/** Those that came back first, and the rest in the order of the server: the one heard of last on top. */
const rows = computed(() => [...(data.value?.data ?? [])].sort((one, other) => Number(other.is_regressed) - Number(one.is_regressed)));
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

// ── Reading one fault ─────────────────────────────────────────────────────────────────────────

const openGroup = ref(null);
const detail = ref(null);
const detailState = ref('idle');

async function read(id) {
    openGroup.value = id;
    detail.value = null;
    problem.value = null;
    if (id === null) return;
    detailState.value = 'loading';

    try {
        const response = await admin.platformError(id);
        // Another one was chosen while this one was on its way.
        if (openGroup.value !== id) return;
        detail.value = response?.data ?? null;
        detailState.value = 'ready';
    } catch {
        if (openGroup.value === id) detailState.value = 'error';
    }
}
const chosen = ref(null);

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
        if (openGroup.value === row.id) await read(row.id);
    } catch (error) {
        problem.value = error?.payload?.problems?.[0] ?? 'request_failed';
    } finally {
        moving.value = null;
    }
}

/** What went wrong, apart from the way there: a fault nobody caught carries its whole trace in its name. */
const headOf = (row) => String(row.title ?? '').split(/\s+(?:Stack trace:|in \/)/)[0];
const at = (moment) => (moment ? formatDateTime(moment, locale.value) : null);
const peopleOf = (row) => tn('admin.errors.people', Number(row.affected_users), { count: count(row.affected_users) });
const factsOf = (row) => [
    { key: 'last', label: t('admin.errors.lastSeen'), value: at(row.last_seen_at) },
    { key: 'first', label: t('admin.errors.firstSeen'), value: at(detail.value?.first_seen_at) },
    { key: 'where', label: t('admin.errors.surface'), value: t(`admin.errors.surfaces.${row.surface}`), sentence: true },
    { key: 'kind', label: t('admin.errors.kind'), value: detail.value?.kind, mono: true },
    { key: 'frame', label: t('admin.errors.frame'), value: row.top_frame, mono: true },
    { key: 'firstIn', label: t('admin.errors.firstRelease'), value: detail.value?.first_seen_release, mono: true },
    { key: 'lastIn', label: t('admin.errors.lastRelease'), value: detail.value?.last_seen_release, mono: true },
    { key: 'by', label: t('admin.errors.movedBy'), value: row.state_changed_by },
    { key: 'why', label: t('admin.errors.stateNote'), value: detail.value?.state_note },
];
const problemSaid = computed(() => (problem.value === null ? null : t(`admin.errors.problems.${problem.value}`, {}, t('admin.errors.problems.request_failed'))));
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.errors.title')" />

        <StateBlock v-if="blocked" :state="state" page @retry="load" />

        <template v-else>
            <!--
                Two counts, and they answer different questions: how much is broken, and how much was declared fixed and came
                back. The second is what somebody has to act on tonight, so it stands on the signal wherever there is one.
            -->
            <Gripping form="step" :wide="8" :reach="150" :rows="[190, 170]" :beside-first="meta?.regressed_total > 0">
                <template #lead="{ grips }"><LegalWorkHealth :grips="grips" /></template>
                <template #beside="{ grips }">
                    <Tile :hue="meta?.regressed_total > 0 ? 'lime' : 'teal'" :title="t('admin.errors.regressedTotal')" :wide="12" :grips="grips">
                        <p class="many"><bdi>{{ meta ? count(meta.regressed_total) : '' }}</bdi></p>
                    </Tile>
                </template>
                <Tile :hue="meta?.open_total > 0 ? 'coral' : 'graphite'" :title="t('admin.errors.openTotal')" :wide="12">
                    <p class="many"><bdi>{{ meta ? count(meta.open_total) : '' }}</bdi></p>
                    <p v-if="meta" class="many__says">{{ locale === 'ar' ? meta?.note_ar : meta?.note }}</p>
                </Tile>
            </Gripping>

            <Sheet :title="t('admin.errors.title')">
                <div class="narrow">
                    <FilterBar>
                        <UiField :label="t('admin.errors.search')">
                            <UiInput :model-value="filters.search" type="search" :placeholder="t('admin.errors.searchHint')" @update:model-value="setFilter('search', $event)" />
                        </UiField>
                        <UiField :label="t('admin.errors.state')">
                            <UiSelect :model-value="filters.state" :options="stateOptions" @update:model-value="setFilter('state', $event)" />
                        </UiField>
                        <UiField :label="t('admin.errors.surface')">
                            <UiSelect :model-value="filters.surface" :options="surfaceOptions" @update:model-value="setFilter('surface', $event)" />
                        </UiField>
                    </FilterBar>
                </div>

                <StateBlock v-if="state === 'loading' && !rows.length" state="loading" :rows="5" />
                <InSheet v-else>
                <ListAndReading v-model:chosen="chosen" :items="rows" :label="t('admin.errors.title')" :name-of="headOf" @reading="read">
                    <template #nothing><StateBlock state="empty" depth="line" :body="t('admin.errors.empty')" /></template>

                    <template #item="{ item: row }">
                        <!-- That it is open is the usual state here and is not said. -->
                        <RowLine class="fault" :name="headOf(row)" :when="at(row.last_seen_at)" :standing="row.is_regressed || row.state !== 'open' ? [stateLabel(row)] : []" :figure-label="t('admin.errors.occurrences')">
                            <!-- Both numbers: forty times by one person and forty by forty people are different faults with the same count. -->
                            <span>{{ count(row.occurrences) }}</span>
                            <span class="people" :class="{ 'occurrences--widespread': row.is_widespread }">{{ peopleOf(row) }}</span>
                            <template #under>{{ t(`admin.errors.surfaces.${row.surface}`) }}</template>
                        </RowLine>
                    </template>

                    <template #reading="{ item: row }">
                        <RecordHead :level="2" :name="headOf(row)" :figure-label="t('admin.errors.occurrences')">
                            <template #figure>{{ count(row.occurrences) }} <span class="people" :class="{ 'occurrences--widespread': row.is_widespread }">{{ peopleOf(row) }}</span></template>
                            <template #standing><span class="state" :data-tone="stateTone(row)">{{ stateLabel(row) }}</span></template>
                        </RecordHead>

                        <div v-if="mayTriage" class="moves">
                            <UiField :label="t('admin.errors.note')" :hint="t('admin.errors.noteHint')" :error="problem === 'ignoring_needs_a_reason' ? problemSaid : null" for-id="fault-note">
                                <UiInput id="fault-note" v-model="note" :placeholder="t('admin.errors.notePlaceholder')" />
                            </UiField>
                            <div class="moves__acts">
                                <UiButton
                                    v-for="next in movesFor(row)"
                                    :key="next"
                                    size="sm"
                                    :variant="next === 'ignored' ? 'ghost' : 'secondary'"
                                    :loading="moving === `${row.id}:${next}`"
                                    @click="move(row, next)"
                                >{{ t(`admin.errors.moves.${next}`) }}</UiButton>
                            </div>
                            <p v-if="problemSaid && problem !== 'ignoring_needs_a_reason'" class="wrong" role="alert">{{ problemSaid }}</p>
                        </div>
                        <p v-else class="quiet">{{ t('admin.errors.readOnly') }}</p>

                        <FactList :facts="factsOf(row)" class="facts" />
                        <FoldedPart v-if="headOf(row) !== row.title" :label="t('admin.errors.whole')"><p class="mono whole"><bdi dir="ltr">{{ row.title }}</bdi></p></FoldedPart>

                        <StateBlock v-if="detailState === 'error'" state="error" depth="line" @retry="read(row.id)" />
                        <StateBlock v-else-if="detailState === 'loading'" state="loading" :rows="3" />
                        <section v-else-if="detail" class="events">
                            <h3>{{ tn('admin.errors.occurrencesHeading', Number(detail.occurrences_shown), { count: count(detail.occurrences_shown) }) }}</h3>
                            <ul>
                                <li v-for="event in detail.events" :key="event.id">
                                    <p>{{ at(event.occurred_at) }}</p>
                                    <p v-if="event.route" class="mono"><bdi>{{ [event.method, event.route, event.status].filter(Boolean).join(' ') }}</bdi></p>
                                    <!--
                                        Who hit it. Shown INSIDE the platform because it is the difference between a mystery and
                                        "ask them what they were doing", and a different decision from sending the name outside,
                                        which has its own switch on the services screen and is off by default.
                                    -->
                                    <p v-if="event.user || event.company" class="quiet"><bdi>{{ [event.user, event.company].filter(Boolean).join(locale === 'ar' ? '، ' : ', ') }}</bdi></p>
                                    <details v-if="event.trace?.length">
                                        <summary>{{ t('admin.errors.trace') }}</summary>
                                        <ol class="trace"><li v-for="(frame, i) in event.trace" :key="i" class="mono"><bdi dir="ltr">{{ frame }}</bdi></li></ol>
                                    </details>
                                </li>
                            </ul>
                        </section>
                    </template>
                </ListAndReading>
                </InSheet>
            </Sheet>
        </template>
    </PageBody>
</template>

<style scoped>
.many { margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.many__says { margin: auto 0 0; line-height: var(--leading-body); color: var(--text-2); }
.narrow { padding: 0 var(--table-inset) var(--space-4); }
.fault :deep(.line__name) { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 3; }
.whole { margin: 0; overflow-wrap: anywhere; }
.people { display: block; font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
.occurrences--widespread { color: var(--critical); }
.state { font-size: var(--type-1); color: var(--text-3); }
.state[data-tone='danger'] { color: var(--critical); }
.state[data-tone='warning'] { color: var(--warning-text); }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.wrong { margin: 0; color: var(--critical); }
.moves { display: grid; gap: var(--space-3); margin-block: var(--space-4); }
.moves__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.facts { margin-block: var(--space-4); }
.mono { font-family: var(--font-mono); font-size: var(--type-0); overflow-wrap: anywhere; }
.events h3 { margin: var(--space-5) 0 var(--space-3); font-size: var(--type-2); font-weight: 500; }
.events ul, .trace { margin: 0; padding: 0; list-style: none; }
.events ul { display: grid; gap: var(--space-4); }
.events p { margin: 0; line-height: var(--leading-body); }
.events summary { min-height: 32px; font-size: var(--type-1); color: var(--text-2); cursor: pointer; }
</style>
