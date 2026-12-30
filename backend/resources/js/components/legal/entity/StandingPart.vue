<script setup>
/*
 * Where a company stands: what is missing from its record, what its books say, and every kind of
 * record there is about it.
 *
 * What is missing is named. A share of a list is not a measure of compliance, and none is given.
 * What is recorded and withheld from this reader is not missing, and is said to be withheld.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import EndsFirst from './EndsFirst.vue';
import FigureStrip from '../../FigureStrip.vue';
import Gripping from '../../layout/Gripping.vue';
import OwnBooks from './OwnBooks.vue';
import OwnersBand from './OwnersBand.vue';
import PageComing from '../../layout/PageComing.vue';
import RecordBoard from './RecordBoard.vue';
import RecordKinds from './RecordKinds.vue';
import ResourceState from '../../ResourceState.vue';
import SignersTile from './SignersTile.vue';
import Split from '../../marks/Split.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import UiButton from '../../UiButton.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatDateRange, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { endingOf, lacking, nameOf } from '../../../lib/entityWords.js';
import { partOf, partPath } from '../../../lib/entityParts.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const { entityId, words } = useEntityRecord();

const twin = useAbout((entity, signal) => api.twin(entity, signal));
const data = computed(() => twin.data.value.data);

const missing = computed(() => data.value.record.not_recorded + data.value.record.falls_short);
const lead = computed(() => {
    if (missing.value > 0) return tn('legal.twin.missing', missing.value);

    return t(data.value.record.withheld > 0 ? 'legal.twin.nothingMissingSeen' : 'legal.twin.nothingMissing');
});
/** What it lacks, by name. A long list names the first of them, and the parts below hold every one. */
const NAMED = 8;
const lacks = computed(() => {
    const absent = data.value.sections.flatMap(({ findings }) => findings)
        .filter(({ state, because }) => ['confirmed', 'unknown'].includes(state) && because !== 'not_yours_to_see');
    const every = [...new Set(lacking(absent, locale.value).flatMap((line) => line.names))];

    return formatList([...every.slice(0, NAMED), every.length > NAMED ? tn('legal.twin.others', every.length - NAMED) : null], locale.value);
});

/** How many of what is recorded. Out of nothing, a count says nothing and is left out. */
const outOf = (some) => (data.value.evidence.recorded > 0 ? t('legal.twin.papersOf', { with: some, all: data.value.evidence.recorded }) : null);

/** What runs out, whatever part of the record holds it. */
const ending = computed(() => endingOf(
    data.value.sections.flatMap(({ facts }) => facts ?? []),
    data.value.sections.flatMap(({ registrations }) => registrations ?? []),
    words.value,
    (kind) => partPath(entityId.value, kind === 'registration' ? 'who' : 'activities'),
));
const register = computed(() => data.value.sections.find(({ key }) => key === 'ownership')?.register ?? null);
/** The part to begin with: the first where something is wrong, else the first with something missing. */
const begin = computed(() => data.value.sections.find(({ state }) => state === 'confirmed') ?? data.value.sections.find((one) => one.not_recorded + one.falls_short > 0) ?? null);

/* ── What its books say ───────────────────────────────────────────────────────────────── */

const position = computed(() => data.value.position);
/** A company that is not on Odoo is read from the entries of its own books. */
const ownEntries = computed(() => position.value.books?.read_from === 'own_entries');
const saidOfBooks = computed(() => (locale.value === 'ar' ? position.value.books?.said_ar : position.value.books?.said));
/** Its taxes are read line by line over the same year, where that year is one a tax page can be asked for. */
const taxLines = computed(() => {
    const [year, begins] = [position.value.tax?.from?.slice(0, 4), position.value.tax?.from?.slice(4)];

    return begins === '-01-01' ? opens(`/legal/tax-position/reconciliation?entity=${entityId.value}&period=${year}`) : null;
});
const figures = computed(() => [
    ...position.value.figures.map((figure) => ({
        key: `${figure.key}-${figure.window}`,
        label: `${nameOf(figure, locale.value)}${locale.value === 'ar' ? '، ' : ', '}${t(`legal.twin.window.${figure.window}`)}`,
        metric: figure.metric,
        kind: figure.currency ? 'money' : 'count',
        note: formatDateRange(figure.from, figure.to, locale.value),
    })),
    ...(position.value.tax ? ['collected', 'paid', 'net'].map((key) => ({
        key: `tax-${key}`, label: t(`legal.twin.tax.${key}`), metric: position.value.tax[key], kind: 'money', to: taxLines.value,
        note: formatDateRange(position.value.tax.from, position.value.tax.to, locale.value),
    })) : []),
]);

/* ── What it owes ─────────────────────────────────────────────────────────────────────── */

const duties = computed(() => data.value.obligations);
const DUTY_STATES = [['non_compliant', 'coral'], ['at_risk', 'amber'], ['pending', 'sky'], ['under_review', 'azure'], ['unknown', 'graphite', true], ['compliant', 'teal'], ['not_applicable', 'petrol']];
const byStanding = computed(() => DUTY_STATES.filter(([state]) => duties.value.counts[state] > 0)
    .map(([state, hue, open]) => ({ key: state, name: t(`legal.twin.duty.${state}`), value: String(duties.value.counts[state]), hue, open: open === true })));
const uncovered = computed(() => formatList(duties.value.places_without_rules.map((place) => nameOf(place, locale.value)), locale.value));
</script>

<template>
  <ResourceState :resource="twin" :rows="8">
    <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" @retry="again" /></template>
    <!-- Where nothing has a last day there is nothing to draw, so what leads lies low over the whole width. -->
    <Gripping v-bind="ending.length > 0 ? { form: 'step', rows: [232, 236] } : { form: 'bay', wide: 7, reach: 96, rows: [176, 200] }">
      <template #lead="{ grips }"><EndsFirst :things="ending" :grips="grips" /></template>
      <template #beside="{ grips }">
        <Tile :title="t(missing > 0 ? 'legal.folder.gap' : 'legal.twin.lead')" :rank="missing > 0 ? 'signal' : null" :hue="missing > 0 ? null : 'graphite'" :wide="12" :grips="grips">
          <p class="gap__lead">{{ lead }}</p>
          <DotCount v-if="missing > 0" :count="missing" :lines="2" />
          <p v-if="lacks" class="gap__names">{{ lacks }}</p>
          <p v-if="data.record.to_check > 0" class="gap__also">{{ tn('legal.twin.alsoToCheck', data.record.to_check) }}</p>
          <p v-if="data.record.withheld > 0" class="gap__also">{{ tn('legal.twin.alsoWithheld', data.record.withheld) }}</p>
          <div v-if="missing > 0 && begin" class="gap__act"><UiButton variant="primary" size="sm" :to="partPath(entityId, partOf(begin.key))">{{ t('legal.twin.open', { part: nameOf(begin, locale) }) }}</UiButton></div>
        </Tile>
      </template>
      <Tile :title="t('legal.owners.title')" hue="orchid" :to="partPath(entityId, 'ownership')"><OwnersBand :register="register" /></Tile>
      <SignersTile />
    </Gripping>

    <Tile :title="t('legal.twin.parts')" :wide="12">
      <RecordBoard :sections="data.sections" :entity="entityId" />
      <template #foot>
        <dl class="proof">
          <div v-if="outOf(data.evidence.with_a_paper)"><dt>{{ t('legal.twin.papers') }}</dt> <dd>{{ outOf(data.evidence.with_a_paper) }}</dd></div>
          <div v-if="outOf(data.evidence.checked)"><dt>{{ t('legal.twin.checked') }}</dt> <dd>{{ outOf(data.evidence.checked) }}</dd></div>
          <div v-if="data.evidence.proposed_by_a_model > 0"><dt>{{ t('legal.twin.proposed') }}</dt> <dd>{{ formatNumber(data.evidence.proposed_by_a_model, { locale }) }}</dd></div>
          <div><dt>{{ t('legal.shared.asOf') }}</dt> <dd>{{ formatDate(data.as_of, locale) }}</dd></div>
        </dl>
      </template>
    </Tile>

    <TileGrid>
      <Tile :title="t('legal.twin.duties')" :wide="6" :to="{ name: 'legal.status', query: { entity: entityId } }">
        <template v-if="duties.on_record > 0">
          <p v-if="duties.next_due_on" class="next"><span>{{ t('legal.twin.nextDue') }}</span> <b>{{ formatDate(duties.next_due_on, locale) }}</b></p>
          <Split :parts="byStanding" :label="t('legal.twin.duties')" :height="72" />
        </template>
        <p v-else class="says">{{ t('legal.twin.noDuties') }}</p>
        <p v-if="uncovered" class="says">{{ t('legal.twin.noRules') }} <b>{{ uncovered }}</b></p>
        <p v-if="duties.unanswered > 0" class="says">{{ isolateFigures(tn('legal.twin.unanswered', duties.unanswered)) }}</p>
      </Tile>
      <Tile :title="t(ownEntries ? 'legal.twin.booksOwn' : 'legal.twin.books')" :wide="6">
        <p v-if="position.companies_to_confirm > 0" class="says">{{ tn('legal.twin.toConfirm', position.companies_to_confirm) }}</p>
        <FigureStrip v-if="position.companies_counted > 0 || ownEntries" :figures="figures" />
        <p v-else class="says">{{ t('legal.twin.noBooks') }}</p>
        <p v-if="saidOfBooks && (ownEntries || position.companies_counted > 0)" class="says">{{ saidOfBooks }}</p>
      </Tile>
    </TileGrid>
    <OwnBooks :books="position.own_books" />

    <Tile :title="t('legal.twin.kinds')" :wide="12">
      <p class="says says--first">{{ t('legal.twin.kindsBody') }}</p>
      <RecordKinds :records="data.records" />
    </Tile>
  </ResourceState>
</template>

<style scoped>
.gap__lead { margin: 0 0 var(--space-3); font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.gap__names { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.gap__also { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.gap__act { margin-block-start: auto; padding-block-start: var(--space-3); }
.proof { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.proof > div { display: flex; gap: var(--space-2); }
.proof dt { color: var(--text-3); }
.proof dd { margin: 0; font-weight: var(--weight-name); }
.next { margin: 0 0 var(--space-4); font-size: var(--type-1); color: var(--text-2); }
.next b { display: block; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-head); color: var(--text); }
.says { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.says--first { margin: 0 0 var(--space-4); }
.says b { font-weight: var(--weight-name); color: var(--text); }
</style>
