<script setup>
/*
 * Names of this entity compared with sanctions lists somebody uploaded.
 *
 * No line here can say "clear". A comparison says which list it used and how old that list was; a
 * likeness is a name on a list that a person still has to look at; and a name nothing was compared
 * with is reported as not compared.
 */
import { computed } from 'vue';
import DataTable from '../../../DataTable.vue';
import DecidedLikenesses from './DecidedLikenesses.vue';
import ExplainNotes from '../../../ExplainNotes.vue';
import LeadFigure from '../../../LeadFigure.vue';
import PageSection from '../../../PageSection.vue';
import ResourceState from '../../../ResourceState.vue';
import StatusChip from '../../../StatusChip.vue';
import UiButton from '../../../UiButton.vue';
import { isolateFigures } from '../../../figureText.js';
import { compliance as api } from '../../../../api/endpoints.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';
import { listCalled, quoted, said, toneOf, wordFor } from '../../../../lib/compliance.js';
import { matchFields, sanctionsListFields, screeningFields } from '../../../../lib/complianceForms.js';
import { formatDate, formatDateTime, formatNumber } from '../../../../lib/format.js';
import { formatPercent } from '../../../../lib/money.js';
import { useAuthStore } from '../../../../stores/auth.js';

const props = defineProps({
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
});

const { t, tn, locale } = useI18n();
const auth = useAuthStore();

const runs = useEntityResource((entity, signal) => api.screenings(entity, signal), () => props.version);
const meta = computed(() => runs.data.value?.meta ?? {});
const rows = computed(() => runs.data.value?.data ?? []);
const count = (n) => formatNumber(n, { locale: locale.value });
/** How alike two spellings are, sent as a share of one and read as a per cent. */
const alike = (share) => formatPercent(Number(share) * 100, { locale: locale.value, decimals: 0 });

/** Likenesses that wait for a person, before the history of what was compared. */
const waiting = computed(() => rows.value.flatMap((run) => run.matches
    .filter((match) => match.adjudication === 'pending')
    .map((match) => ({ ...match, compared: run.subject_label, as: run.subject_kind, list: run.list }))));
/** With nothing compared there is no count to print: a nought would read as "nothing found". */
const position = computed(() => (meta.value.position?.state === 'unavailable' ? meta.value.position : { state: 'ok', value: String(waiting.value.length) }));

const listNamed = (list) => listCalled(list, { t, locale: locale.value });

const matchColumns = computed(() => [
    { key: 'compared', label: t('legal.compliance.screening.compared'), primary: true },
    { key: 'name_on_list', label: t('legal.compliance.screening.onTheList') },
    { key: 'likeness', label: t('legal.compliance.screening.likeness'), numeric: true },
    { key: 'list', label: t('legal.compliance.screening.list') },
    ...(auth.can('legal.approve_actions') ? [{ key: 'decide', label: t('legal.compliance.screening.decision') }] : []),
]);
const runColumns = computed(() => [
    { key: 'subject_label', label: t('legal.compliance.screening.compared'), primary: true },
    { key: 'outcome', label: t('legal.compliance.screening.outcome') },
    { key: 'potential_matches', label: t('legal.compliance.screening.similar'), numeric: true },
    { key: 'ran_at', label: t('legal.compliance.screening.when') },
]);
const listColumns = computed(() => [
    { key: 'publisher', label: t('legal.compliance.screening.publisher'), primary: true },
    { key: 'published_on', label: t('legal.compliance.screening.publishedOn') },
    { key: 'names', label: t('legal.compliance.screening.names'), numeric: true },
    { key: 'usable', label: t('legal.compliance.screening.usable') },
]);

/** What a comparison came to, in one line. A name nobody found is never called clear. */
function came({ data }) {
    const runs = [data].flat().filter((run) => run.potential_matches !== null);
    const found = runs.reduce((sum, run) => sum + run.potential_matches, 0);

    if (runs.length === 0) return t('legal.compliance.screening.nothingCompared');

    return found > 0 ? tn('legal.compliance.screening.found', found, { n: count(found) }) : t('legal.compliance.screening.noneFound');
}
const compareOne = () => props.actions.ask({
    title: t('legal.compliance.screening.compareOne'),
    fields: screeningFields(t, meta.value.words),
    note: t('legal.compliance.screening.compareNote'),
    save: (values) => api.screen(props.entity, values),
    saveLabel: t('legal.compliance.screening.compare'),
    done: came,
});
const compareAll = () => props.actions.act('screen', () => api.screen(props.entity, { everybody_on_file: true }), came);
/** What was said the last time these two were compared, for whoever is asked again. */
const lastTime = ({ before }) => (before ? [
    t('legal.compliance.screening.lastTime', {
        decision: quoted(wordFor(meta.value.words.adjudications, before.adjudication, locale.value)),
        name: quoted(before.decided_by), when: formatDateTime(before.decided_at, locale.value), reason: quoted(before.reason),
    }),
    ...(before.marked ? [t('legal.compliance.screening.stillMarked')] : []),
] : []);
const decide = (match) => props.actions.ask({
    title: t('legal.compliance.screening.decideTitle'),
    fields: matchFields(t, meta.value.words, { opensRisk: auth.can('legal.manage_obligations') && !match.open_risk_id }),
    note: [
        t('legal.compliance.screening.decideNote', { name: quoted(match.compared), listed: quoted(match.name_on_list) }),
        ...lastTime(match),
        t('legal.compliance.screening.follows'),
    ].join(' '),
    save: (values) => api.decideMatch(props.entity, match.id, values),
});
const addList = () => props.actions.ask({
    title: t('legal.compliance.screening.addList'),
    fields: sanctionsListFields(t),
    note: t('legal.compliance.screening.listNote'),
    save(values) {
        const form = new FormData();
        for (const [key, value] of Object.entries(values)) if (value !== null) form.append(key, value);

        return api.addSanctionsList(form);
    },
});
</script>

<template>
  <ResourceState :resource="runs" :rows="4">
    <LeadFigure :label="t('legal.compliance.screening.waiting')" :metric="position" kind="count">
      <p v-if="meta.position.meta.runs_that_searched_a_dated_list > 0" class="line">{{ isolateFigures(tn('legal.compliance.screening.searched', meta.position.meta.runs_that_searched_a_dated_list, { n: count(meta.position.meta.runs_that_searched_a_dated_list) })) }}</p>
      <p v-if="meta.position.meta.runs_that_reached_no_usable_list > 0" class="line">{{ isolateFigures(tn('legal.compliance.screening.notSearched', meta.position.meta.runs_that_reached_no_usable_list, { n: count(meta.position.meta.runs_that_reached_no_usable_list) })) }}</p>
      <p v-if="meta.listed > 0" class="line line--listed">{{ isolateFigures(tn('legal.compliance.screening.listed', meta.listed, { n: count(meta.listed) })) }}</p>
      <p class="line">{{ t('legal.compliance.screening.neverClear') }}</p>
      <template v-if="actions.mayWrite.value" #answer>
        <p class="do">
          <UiButton v-if="meta.on_file > 0" size="sm" variant="primary" :loading="actions.busy.value === 'screen'" @click="compareAll">{{ isolateFigures(tn('legal.compliance.screening.compareAll', meta.on_file, { n: count(meta.on_file) })) }}</UiButton>
          <UiButton size="sm" @click="compareOne">{{ t('legal.compliance.screening.compareOne') }}</UiButton>
        </p>
      </template>
    </LeadFigure>

    <PageSection v-if="waiting.length > 0" :title="t('legal.compliance.screening.toDecide')" framed>
      <DataTable :columns="matchColumns" :rows="waiting">
        <template #cell-compared="{ row }"><bdi>{{ row.compared }}</bdi><span class="quiet block">{{ wordFor(meta.words.subject_kinds, row.as, locale) }}</span></template>
        <template #cell-name_on_list="{ row }"><bdi>{{ row.name_on_list }}</bdi> <span class="quiet mono"><bdi>{{ row.reference }}</bdi></span></template>
        <template #cell-likeness="{ value }">{{ alike(value) }}</template>
        <template #cell-list="{ value }"><span class="quiet">{{ listNamed(value) }}</span></template>
        <template #cell-decide="{ row }"><UiButton size="sm" @click="decide(row)">{{ t('legal.compliance.screening.decide') }}</UiButton></template>
      </DataTable>
    </PageSection>

    <DecidedLikenesses v-if="meta.decisions?.length > 0" :entity="entity" :actions="actions" :decisions="meta.decisions" :words="meta.words" />

    <PageSection :title="t('legal.compliance.screening.history')" framed>
      <DataTable :columns="runColumns" :rows="rows" :empty-text="t('legal.compliance.screening.noRuns')">
        <template #cell-subject_label="{ row }"><bdi>{{ row.subject_label }}</bdi><span class="quiet block">{{ wordFor(meta.words.subject_kinds, row.subject_kind, locale) }}</span></template>
        <template #cell-outcome="{ row }">
          <StatusChip :tone="row.outcome === 'blocked' ? 'warning' : toneOf(row.outcome)" :label="wordFor(meta.words.outcomes, row.outcome, locale)" />
          <span v-if="row.list" class="quiet block">{{ listNamed(row.list) }}</span>
          <span v-if="said(row, locale, 'because')" class="quiet block">{{ said(row, locale, 'because') }}</span>
        </template>
        <template #cell-potential_matches="{ row }">
          <template v-if="row.potential_matches !== null">{{ count(row.potential_matches) }}</template>
          <span v-else class="quiet">{{ t('legal.compliance.screening.notCompared') }}</span>
        </template>
        <template #cell-ran_at="{ row }">{{ formatDateTime(row.ran_at, locale) }}</template>
      </DataTable>
    </PageSection>

    <PageSection :title="t('legal.compliance.screening.lists')" framed>
      <template v-if="auth.can('legal.manage_settings')" #actions><UiButton size="sm" @click="addList">{{ t('legal.compliance.screening.addList') }}</UiButton></template>
      <DataTable :columns="listColumns" :rows="meta.lists" :empty-text="t('legal.compliance.screening.noLists')">
        <template #cell-publisher="{ row }"><bdi>{{ said(row, locale, 'publisher') }}</bdi></template>
        <template #cell-published_on="{ value }">{{ value ? formatDate(value, locale) : t('legal.compliance.screening.undatedList') }}</template>
        <template #cell-names="{ value }">{{ count(value) }}</template>
        <template #cell-usable="{ row }">
          <StatusChip :tone="row.usable ? 'positive' : 'warning'" :label="t(row.usable ? 'legal.compliance.screening.isUsable' : 'legal.compliance.screening.notUsable')" />
          <span v-if="said(row, locale, 'because')" class="quiet block">{{ said(row, locale, 'because') }}</span>
        </template>
      </DataTable>
    </PageSection>

    <ExplainNotes :title="t('legal.compliance.screening.howTitle')" :notes="[t('legal.compliance.screening.howCompared', { likeness: alike(meta.likeness_from) })]" />
  </ResourceState>
</template>

<style scoped>
.line { margin: 0; }
.line--listed { font-weight: 500; color: var(--text); }
.do { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-3) 0 0; }
.quiet { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.block { display: block; max-width: 30rem; }
</style>
