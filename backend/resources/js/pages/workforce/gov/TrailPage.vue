<script setup>
/*
 * Who did what in this office, and when. It is read out of the one trail of the platform; nothing in it is changed or
 * deleted here. The acts are drawn over their rows as a score with a line for everybody, and stand under it by the day.
 */
import { computed, ref } from 'vue';
import FirstShape from '../../../components/ui/FirstShape.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import TrailDays from '../../../components/workforce/gov/TrailDays.vue';
import TrailScore from '../../../components/workforce/gov/TrailScore.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { clockInView, formatDate, formatList, formatTime } from '../../../lib/format.js';
import { daysIn } from '../../../lib/intl.js';
import { isolateFigures } from '../../../components/figureText.js';
import { nameOf, namesOf, pageOfEntry } from '../../../lib/workforce/gov.js';
import { toldAs } from '../../../lib/workforce/states.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, locale } = useI18n();
const word = (key, values, otherwise) => t(`workforce.gov.trail.${key}`, values, otherwise);
const list = useWorkforceList((ask, params) => ask('/trail', params), ['action', 'person', 'from', 'to']);
const actionOf = (key) => t(`admin.audit.actions.${key}`, {}, word('another'));

const actions = computed(() => [{ value: '', label: word('allActions') }, ...(list.meta.value?.actions ?? []).map((key) => ({ value: key, label: actionOf(key) })).sort((one, other) => one.label.localeCompare(other.label, locale.value))]);
const people = computed(() => [{ value: '', label: word('allPeople') }, ...(list.meta.value?.people ?? []).map((one) => ({ value: String(one.id), label: one.name }))]);
const aboutOf = (about) => (about ? word('about', { kind: word(`kinds.${about.kind}`, {}, word('record')), n: String(about.id) }) : null);
function sayOf(one) {
    if (one.names) return formatList(namesOf(one.names, locale.value), locale.value);
    const [from, to] = [one.from, one.to].map((side) => side && (one.what === 'state' ? stateOf(one.of, side) : nameOf(side, locale.value)));

    return from ? word('fromTo', { from, to: to ?? word('nothing') }) : to ?? word('nothing');
}
const stateOf = (of, state) => t(`workforce.parts.states.${of}.${toldAs(of, state).key}`);

const said = (at, how) => daysIn(locale.value === 'ar' ? 'ar-u-nu-latn-ca-gregory' : 'en-GB', { timeZone: clockInView(), ...how }).format(new Date(at));
/** One entry in words, with its day and its minute by the clock of the office. */
const entries = computed(() => list.rows.value.map((row) => ({
    id: row.id, at: row.at, day: formatDate(row.at, locale.value), number: said(row.at, { day: 'numeric' }), month: said(row.at, { month: 'long', year: 'numeric' }), short: said(row.at, { day: 'numeric', month: 'short' }), clock: formatTime(row.at, locale.value),
    what: actionOf(row.action), about: aboutOf(row.about), to: pageOfEntry(row.about), said: row.said.map((one) => ({ key: one.what, label: word(`said.${one.what}`), text: sayOf(one) })),
    who: row.by ? { key: String(row.by.id), id: row.by.id, name: row.by.name, face: { being: 'person', name: row.by.name } } : { key: 'platform', id: null, name: word('platform'), face: null },
})));
/** An office that has just begun: these few are read at one look, and nothing is searched or drawn of them. */
const isYoung = computed(() => !list.isNarrowed.value && list.meta.value !== null && list.meta.value.total <= 6 && entries.value.length > 0);
const pointed = ref(null);
</script>

<template>
  <WorkforcePage :title="t('workforce.gov.pages.trail')" :subtitle="word('subtitle')">
    <NothingYet v-if="list.isFirst.value" shape="days" :text="word('none')" />
    <div v-else-if="isYoung">
      <Tile rank="lead" :wide="12" :title="word('columns.action')"><TrailDays :entries="entries" large /></Tile>
      <FirstShape class="comes" shape="rows" />
    </div>
    <template v-else>
      <Tile v-if="entries.length > 0" rank="lead" :wide="12" :title="word('acts')" :period="list.meta.value.total > entries.length ? isolateFigures(word('drawn', { n: entries.length })) : null">
        <div class="lead"><p class="lead__count"><FigureText :value="list.meta.value.total" kind="count" /></p><TrailScore :entries="entries" :lit="pointed" :chosen="list.filters.value.person" @choose="(person) => list.set({ person })" /></div>
      </Tile>
      <!-- Entries that do not come leave what narrows them, for it may be that which stands in their way. -->
      <FilterBar v-if="list.meta.value || ['error', 'offline'].includes(list.resource.state.value)" class="narrow" :hidden="['from', 'to'].filter((name) => list.filters.value[name] !== '').length">
        <UiField :label="word('action')" for-id="trail-action"><UiSelect id="trail-action" :model-value="list.filters.value.action" :options="actions" @update:model-value="(action) => list.set({ action })" /></UiField>
        <UiField :label="word('person')" for-id="trail-person"><UiSelect id="trail-person" :model-value="list.filters.value.person" :options="people" @update:model-value="(person) => list.set({ person })" /></UiField>
        <template #more>
          <UiField :label="word('from')" for-id="trail-from"><UiInput id="trail-from" type="date" :model-value="list.filters.value.from" @update:model-value="(from) => list.set({ from })" /></UiField>
          <UiField :label="word('to')" for-id="trail-to"><UiInput id="trail-to" type="date" :model-value="list.filters.value.to" @update:model-value="(to) => list.set({ to })" /></UiField>
        </template>
      </FilterBar>
      <WorkforceRegion quiet framed :plain="!list.meta.value" :title="t('workforce.gov.pages.trail')" :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word(list.isNarrowed.value ? 'noneOfThese' : 'none')" :rows="8">
        <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :wide="12" :rows="[260]" @retry="again" /></template>
        <template #empty><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ t('workforce.work.results.showAll') }}</UiButton></template>
        <div class="under"><TrailDays :entries="entries" @point="(id) => { pointed = id; }" /></div>
        <TablePager v-if="list.meta.value.total > 25" :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
      </WorkforceRegion>
    </template>
  </WorkforcePage>
</template>

<style scoped>
.lead { display: grid; grid-template-columns: minmax(120px, auto) minmax(0, 1fr); align-items: center; gap: var(--space-4) var(--space-7); }
.lead__count { margin: 0; font-size: var(--figure-lead); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.comes { block-size: clamp(0px, calc(100dvh - 440px), 400px); margin-block-start: var(--space-6); }
@media (max-width: 760px) { .comes { display: none; } }
.narrow { margin-block: var(--space-3); }
.under { padding-inline: var(--space-5); }
@media (max-width: 760px) { .lead { grid-template-columns: minmax(0, 1fr); } .under { padding-inline: var(--space-4); } }
</style>
