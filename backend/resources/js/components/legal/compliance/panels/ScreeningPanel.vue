<script setup>
/*
 * Names of this entity compared with sanctions lists somebody uploaded. The pairs that wait for a person lead: the name on file, the
 * name on the list, and between them how alike the two are written, each with its decision beside it. A party confirmed to be the listed
 * one stands beside them on coral. What was compared, with what, and the lists are one sheet under it, the comparisons that found
 * nothing in one line.
 *
 * No line here can say "clear". A comparison says which list it used and how old that list was; a
 * likeness is a name on a list that a person still has to look at; and a name nothing was compared
 * with is reported as not compared.
 */
import { computed } from 'vue';
import DecidedLikenesses from './DecidedLikenesses.vue';
import ExplainNotes from '../../../ExplainNotes.vue';
import FigureText from '../../../ui/FigureText.vue';
import Gripping from '../../../layout/Gripping.vue';
import HoldsLine from '../HoldsLine.vue';
import NoteLine from '../../../ui/NoteLine.vue';
import ResourceState from '../../../ResourceState.vue';
import Sheet from '../../../layout/Sheet.vue';
import SheetPart from '../../../layout/SheetPart.vue';
import StatusChip from '../../../StatusChip.vue';
import Stretch from '../../../marks/Stretch.vue';
import Tile from '../../../layout/Tile.vue';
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

const decides = computed(() => auth.can('legal.approve_actions'));
/** What still asks something of somebody: a confirmed party, and one that could not be told. The rest is settled. */
const marked = computed(() => (meta.value.decisions ?? []).filter((one) => one.marked || one.adjudication === 'inconclusive'));
const settled = computed(() => (meta.value.decisions ?? []).filter((one) => !marked.value.includes(one)));
/** Comparisons that found a likeness, that could not be made or that have a reason, are read one by one; those that found none are named together. */
const isSilent = (row) => row.potential_matches === 0 && !said(row, locale.value, 'because');
const spoke = computed(() => rows.value.filter((row) => !isSilent(row)));
const silent = computed(() => rows.value.filter(isSilent));
/** The list and the moment all of them share. */
const sameList = computed(() => {
    const lists = new Set(rows.value.map((row) => (row.list ? listNamed(row.list) : '')));

    return lists.size === 1 ? [...lists][0] : null;
});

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
    about: [match.compared, match.name_on_list],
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
    <Gripping form="step" :wide="marked.length > 0 || actions.mayWrite.value ? 8 : 12" :rows="[150, 150]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.compliance.screening.waiting')" :wide="12" :grips="grips">
          <p class="figure"><FigureText :metric="position" kind="count" /></p>
          <p v-if="position.state !== 'ok' && said(position, locale, 'detail')" class="quiet">{{ said(position, locale, 'detail') }}</p>
          <ul v-if="waiting.length > 0" class="pairs">
            <li v-for="row in waiting" :key="row.id">
              <span class="pairs__name"><bdi>{{ row.compared }}</bdi><small>{{ wordFor(meta.words.subject_kinds, row.as, locale) }}</small></span>
              <span class="pairs__alike">
                <span class="num">{{ alike(row.likeness) }}</span>
                <span class="pairs__bar" aria-hidden="true"><Stretch look="rest" :round="4" /><Stretch hue="amber" :round="4" :style="{ inlineSize: `${Number(row.likeness) * 100}%` }" /></span>
                <span class="sr-only">{{ t('legal.compliance.screening.likeness') }}</span>
              </span>
              <span class="pairs__name"><bdi>{{ row.name_on_list }}</bdi><small><bdi class="mono">{{ row.reference }}</bdi> {{ listNamed(row.list) }}</small></span>
              <UiButton v-if="decides" size="sm" variant="primary" @click="decide(row)">{{ t('legal.compliance.screening.decide') }}</UiButton>
            </li>
          </ul>
          <!-- One that was confirmed to be on a list is counted also where the decision is not among those shown. -->
          <p v-if="meta.listed > 0 && marked.length === 0" class="listed">{{ isolateFigures(tn('legal.compliance.screening.listed', meta.listed, { n: count(meta.listed) })) }}</p>
          <NoteLine class="foot" :notes="[t('legal.compliance.screening.neverClear')]" />
        </Tile>
      </template>
      <template v-if="marked.length > 0 || actions.mayWrite.value" #beside="{ grips }">
        <Tile v-if="marked.length > 0" hue="coral" :title="t('legal.compliance.screening.decided')" :grips="grips">
          <p v-if="meta.listed > 0" class="listed">{{ isolateFigures(tn('legal.compliance.screening.listed', meta.listed, { n: count(meta.listed) })) }}</p>
          <DecidedLikenesses :entity="entity" :actions="actions" :decisions="marked" :words="meta.words" />
        </Tile>
        <Tile v-else :title="t('legal.compliance.screening.history')" :grips="grips">
          <p v-if="meta.position.meta.runs_that_searched_a_dated_list > 0" class="quiet">{{ isolateFigures(tn('legal.compliance.screening.searched', meta.position.meta.runs_that_searched_a_dated_list, { n: count(meta.position.meta.runs_that_searched_a_dated_list) })) }}</p>
          <p v-if="meta.position.meta.runs_that_reached_no_usable_list > 0" class="quiet">{{ isolateFigures(tn('legal.compliance.screening.notSearched', meta.position.meta.runs_that_reached_no_usable_list, { n: count(meta.position.meta.runs_that_reached_no_usable_list) })) }}</p>
          <p class="do">
            <UiButton v-if="meta.on_file > 0" size="sm" :loading="actions.busy.value === 'screen'" @click="compareAll">{{ isolateFigures(tn('legal.compliance.screening.compareAll', meta.on_file, { n: count(meta.on_file) })) }}</UiButton>
            <UiButton size="sm" @click="compareOne">{{ t('legal.compliance.screening.compareOne') }}</UiButton>
          </p>
        </Tile>
      </template>
    </Gripping>

    <slot />

    <Sheet>
      <SheetPart :title="t('legal.compliance.screening.history')" :note="sameList">
        <template v-if="actions.mayWrite.value && marked.length > 0" #acts>
          <UiButton v-if="meta.on_file > 0" size="sm" :loading="actions.busy.value === 'screen'" @click="compareAll">{{ isolateFigures(tn('legal.compliance.screening.compareAll', meta.on_file, { n: count(meta.on_file) })) }}</UiButton>
          <UiButton size="sm" @click="compareOne">{{ t('legal.compliance.screening.compareOne') }}</UiButton>
        </template>
        <template v-if="marked.length > 0 || !actions.mayWrite.value">
          <p v-if="meta.position.meta.runs_that_searched_a_dated_list > 0" class="quiet">{{ isolateFigures(tn('legal.compliance.screening.searched', meta.position.meta.runs_that_searched_a_dated_list, { n: count(meta.position.meta.runs_that_searched_a_dated_list) })) }}</p>
          <p v-if="meta.position.meta.runs_that_reached_no_usable_list > 0" class="quiet">{{ isolateFigures(tn('legal.compliance.screening.notSearched', meta.position.meta.runs_that_reached_no_usable_list, { n: count(meta.position.meta.runs_that_reached_no_usable_list) })) }}</p>
        </template>
        <p v-if="rows.length === 0" class="quiet">{{ t('legal.compliance.screening.noRuns') }}</p>
        <ul v-else class="runs">
          <li v-for="row in spoke" :key="row.id">
            <span class="runs__who"><bdi>{{ row.subject_label }}</bdi> <small>{{ wordFor(meta.words.subject_kinds, row.subject_kind, locale) }}</small></span>
            <span class="quiet">
              <StatusChip v-if="row.outcome !== 'completed'" :tone="row.outcome === 'blocked' ? 'warning' : toneOf(row.outcome)" :label="wordFor(meta.words.outcomes, row.outcome, locale)" />
              <template v-if="row.potential_matches !== null">{{ isolateFigures(t('legal.compliance.countOf', { what: t('legal.compliance.screening.similar'), n: count(row.potential_matches) })) }}</template>
              <template v-else>{{ t('legal.compliance.screening.notCompared') }}</template>
              <template v-if="row.list && sameList === null">{{ ' ' }}{{ listNamed(row.list) }}</template>
              <template v-if="said(row, locale, 'because')">{{ ' ' }}{{ said(row, locale, 'because') }}</template>
            </span>
            <span class="quiet runs__when">{{ formatDateTime(row.ran_at, locale) }}</span>
          </li>
        </ul>
        <HoldsLine :counted="false" :word="isolateFigures(t('legal.compliance.countOf', { what: t('legal.compliance.screening.similar'), n: count(0) }))" icon="minus" hue="graphite" :items="silent.map((row) => ({ key: row.id, name: row.subject_label }))">
          <ul class="runs">
            <li v-for="row in silent" :key="row.id">
              <span class="runs__who"><bdi>{{ row.subject_label }}</bdi> <small>{{ wordFor(meta.words.subject_kinds, row.subject_kind, locale) }}</small></span>
              <span class="quiet">{{ wordFor(meta.words.outcomes, row.outcome, locale) }}<template v-if="row.list && sameList === null">{{ ' ' }}{{ listNamed(row.list) }}</template></span>
              <span class="quiet runs__when">{{ formatDateTime(row.ran_at, locale) }}</span>
            </li>
          </ul>
        </HoldsLine>
      </SheetPart>
      <SheetPart v-if="settled.length > 0"><DecidedLikenesses folded :entity="entity" :actions="actions" :decisions="settled" :words="meta.words" /></SheetPart>
      <SheetPart :title="t('legal.compliance.screening.lists')">
        <template v-if="auth.can('legal.manage_settings')" #acts><UiButton size="sm" @click="addList">{{ t('legal.compliance.screening.addList') }}</UiButton></template>
        <p v-if="meta.lists.length === 0" class="quiet">{{ t('legal.compliance.screening.noLists') }}</p>
        <ul v-else class="runs">
          <li v-for="row in meta.lists" :key="row.id">
            <span class="runs__who"><bdi>{{ said(row, locale, 'publisher') }}</bdi></span>
            <span class="quiet">
              {{ isolateFigures(t('legal.compliance.countOf', { what: t('legal.compliance.screening.names'), n: count(row.names) })) }}
              <StatusChip v-if="!row.usable" tone="warning" :label="`${t('legal.compliance.screening.usable')}: ${t('legal.compliance.screening.notUsable')}`" />
              <template v-if="said(row, locale, 'because')">{{ ' ' }}{{ said(row, locale, 'because') }}</template>
            </span>
            <span class="quiet runs__when">{{ row.published_on ? formatDate(row.published_on, locale) : t('legal.compliance.screening.undatedList') }}</span>
          </li>
        </ul>
      </SheetPart>
    </Sheet>

    <ExplainNotes :title="t('legal.compliance.screening.howTitle')" :notes="[t('legal.compliance.screening.howCompared', { likeness: alike(meta.likeness_from) })]" />
  </ResourceState>
  <slot v-if="runs.blocked.value" />
</template>

<style scoped>
.figure { margin: 0; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
/* The word for a figure there is none of reaches below its line. */
.figure + .quiet { margin-block-start: var(--space-3); }
.listed { margin: 0 0 var(--space-3); font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.do { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-3) 0 0; }
.foot { margin-block-start: auto; padding-block-start: var(--space-4); }
/* Two spellings and how alike they are: the name on file, the likeness, the name on the list. */
.pairs { display: grid; gap: var(--space-4); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.pairs li { display: grid; gap: var(--space-2) var(--space-5); align-items: center; }
.pairs__name { display: grid; min-inline-size: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.pairs small, .runs small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.pairs__alike { display: grid; gap: var(--space-1); font-size: var(--type-1); color: var(--text); }
.pairs__bar { position: relative; block-size: var(--space-2); }
.pairs__bar > * { position: absolute; inset-block: 0; inset-inline-start: 0; block-size: 100%; }
.pairs li > :deep(button) { justify-self: start; }
.runs { display: grid; gap: var(--space-3); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.runs li { display: grid; gap: 0 var(--space-5); align-items: baseline; }
.runs__who { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
@media (min-width: 720px) {
    .pairs li { grid-template-columns: minmax(0, 1fr) 7rem minmax(0, 1fr) auto; }
    .runs li { grid-template-columns: minmax(0, 1.4fr) minmax(0, 1.6fr) auto; }
    .runs__when { text-align: end; }
}
</style>
