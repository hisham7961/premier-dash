<script setup>
/*
 * What happened to one legal entity, day by day, the latest first: what was asked, written, decided, filed
 * and put on file, each read from the record that holds it.
 *
 * A line the reader may no longer read keeps its day and its kind and says so. Left out, it would
 * read as a day on which nothing happened.
 */
import { computed, useId } from 'vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LegalRegister from '../../components/legal/LegalRegister.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NameCell from '../../components/legal/NameCell.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import WorkspaceTabs from '../../components/legal/workspace/WorkspaceTabs.vue';
import { legalWorkspace as api } from '../../api/endpoints.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const id = useId();
const list = useLegalList(
    (entity, { kind, ...asked }, signal) => api.history(entity, { ...asked, ...(kind ? { kinds: [kind] } : {}) }, signal),
    ['kind', 'from', 'to'],
);
const { rows, meta, filters } = list;

const words = (key, values) => t(`legal.workspace.history.${key}`, values);
const told = (one) => said(one, locale.value);
const count = (value) => formatNumber(value, { locale: locale.value });

const kinds = computed(() => (meta.value?.kinds ?? []).map((kind) => ({ value: kind.key, label: t('legal.workspace.review.counted', { what: told(kind), n: count(kind.count) }) })));
/** The lines of one page under their days, in the order the server gives them. */
const days = computed(() => rows.value.reduce((all, row) => {
    if (all.at(-1)?.on !== row.on) all.push({ on: row.on, lines: [] });
    all.at(-1).lines.push(row);

    return all;
}, []));

/** What a line is about: its title, or why there is none to read. */
const about = (row) => (row.withheld ? told(row.note) : row.masked ? words('masked') : told(row.title) ?? words('untitled'));

const notes = computed(() => [
    meta.value.withheld > 0 && tn('legal.workspace.history.withheld', meta.value.withheld, { n: count(meta.value.withheld) }),
    told(meta.value.consultations_are),
    told(meta.value.statement),
].filter(Boolean));
</script>

<template>
  <LegalPage :title="t('legal.workspace.title')" :subtitle="t('legal.workspace.subtitle')" entity>
    <WorkspaceTabs />
    <LegalRegister :list="list" :noun="words('title')" :notes="[words('body')]" :nothing="words(list.narrowed() > 0 ? 'noneOfThese' : 'noneBody')">
      <template #bar>
        <FilterBar :clear="list.narrowed() > 0 ? () => list.clear() : null">
          <UiField :label="words('show')" :for-id="`${id}-kind`">
            <UiSelect :id="`${id}-kind`" :model-value="filters.kind" :options="kinds" :placeholder="words('all')" @update:model-value="list.set({ kind: $event })" />
          </UiField>
          <UiField :label="words('from')" :for-id="`${id}-from`">
            <UiInput :id="`${id}-from`" type="date" :model-value="filters.from" @update:model-value="list.set({ from: $event })" />
          </UiField>
          <UiField :label="words('to')" :for-id="`${id}-to`">
            <UiInput :id="`${id}-to`" type="date" :model-value="filters.to" @update:model-value="list.set({ to: $event })" />
          </UiField>
        </FilterBar>
      </template>
      <template v-if="list.narrowed() > 0" #nothing><UiButton size="sm" variant="secondary" @click="list.clear()">{{ t('legal.frame.clearFilters') }}</UiButton></template>
      <template #default>
        <ol class="days">
          <li v-for="day in days" :key="day.on" class="day">
            <p class="day__on"><time :datetime="day.on">{{ formatDate(day.on, locale) }}</time></p>
            <ul class="day__lines">
              <li v-for="row in day.lines" :key="row.key" class="line">
                <div><NameCell :to="row.withheld ? null : row.href" :name="about(row)" :under="[told(row.what), told(row.detail), row.day_is === 'recorded' ? words('entered') : null]" /></div>
                <p class="line__stands">{{ told(row.state) }}<bdi v-if="row.by">{{ row.by }}</bdi></p>
              </li>
            </ul>
          </li>
        </ol>
        <ListNotes :notes="notes" />
      </template>
    </LegalRegister>
  </LegalPage>
</template>

<style scoped>
.days, .day__lines { margin: 0; padding: 0; list-style: none; }
.days { display: grid; gap: var(--space-6); padding: var(--space-4) var(--table-inset); }
.day { display: grid; gap: var(--space-3) var(--space-5); }
.day__on { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); font-variant-numeric: tabular-nums; }
.day__lines { display: grid; gap: var(--space-4); min-width: 0; }
.line { display: grid; gap: 0 var(--space-5); min-width: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.line__stands { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.line__stands bdi { color: var(--text-3); }
@media (min-width: 900px) {
    .day { grid-template-columns: 10rem minmax(0, 1fr); }
    .line { grid-template-columns: minmax(0, 1fr) 16rem; }
    .line__stands { display: grid; justify-items: end; align-content: start; text-align: end; }
}
</style>
