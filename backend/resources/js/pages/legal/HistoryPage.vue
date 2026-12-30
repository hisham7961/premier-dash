<script setup>
/*
 * What happened to one legal entity, day by day, the latest first: what was asked, written, decided, filed
 * and put on file, each read from the record that holds it.
 *
 * A line the reader may no longer read keeps its day and its kind and says so. Left out, it would
 * read as a day on which nothing happened.
 */
import { computed, useId } from 'vue';
import Beads from '../../components/records/Beads.vue';
import FirstFew from '../../components/FirstFew.vue';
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
import { useComing } from '../../composables/useComing.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const id = useId();
const list = useLegalList(
    (entity, { kind, ...asked }, signal) => api.history(entity, { ...asked, ...(kind ? { kinds: [kind] } : {}) }, signal),
    ['kind', 'from', 'to'],
);
const { rows, meta, filters } = list;
const isComing = useComing(list.resource);

const words = (key, values) => t(`legal.workspace.history.${key}`, values);
const told = (one) => said(one, locale.value);
const count = (value) => formatNumber(value, { locale: locale.value });

const kinds = computed(() => (meta.value?.kinds ?? []).map((kind) => ({ value: kind.key, label: t('legal.workspace.review.counted', { what: told(kind), n: count(kind.count) }) })));
/** What the history is made of, one bead a record: pressed, a kind is all that is shown. */
const HUES = { consultation: 'orchid', letter: 'azure', decision: 'violet', filing: 'amber', paper: 'graphite', review: 'teal' };
const made = computed(() => (meta.value?.kinds ?? []).filter(({ count: held }) => held > 0).map((one) => ({ key: one.key, name: told(one), held: one.count, hue: HUES[one.key] ?? 'sky' })));
const kind = computed({ get: () => filters.value.kind || null, set: (key) => list.set({ kind: key ?? undefined }) });

/** Lines one after another that read alike but for the record they open: the first stands for them, and the rest are one press away. */
const likeness = (row) => JSON.stringify([row.kind, told(row.what), about(row), told(row.detail), told(row.state), row.by, row.day_is]);
/** The lines of one page under their days, in the order the server gives them. */
const days = computed(() => rows.value.reduce((all, row) => {
    if (all.at(-1)?.on !== row.on) all.push({ on: row.on, sets: [] });
    const day = all.at(-1), same = day.sets.at(-1);
    if (same && likeness(same[0]) === likeness(row)) same.push(row);
    else day.sets.push([row]);

    return all;
}, []));

/** So many alike are read one by one. */
const ALIKE = 3;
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
    <LegalRegister :list="list" :opening="isComing || made.length > 1 ? 'corner' : 'band'" :noun="words('title')" :notes="[words('body')]" :nothing="words(list.narrowed() > 0 ? 'noneOfThese' : 'noneBody')">
      <template v-if="made.length > 1" #drawing>
        <Beads v-model="kind" :label="words('what')" :groups="made" picks :each="(n) => tn('records.eachBead', n)" />
      </template>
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
              <li v-for="set in day.sets" :key="set[0].key">
                <FirstFew v-slot="{ rows: shown }" :rows="set" :most="set.length > ALIKE ? 1 : ALIKE">
                  <ul class="day__lines">
                    <li v-for="row in shown" :key="row.key" class="line">
                      <div><NameCell :to="row.withheld ? null : row.href" :name="about(row)" :under="[told(row.what), told(row.detail), row.day_is === 'recorded' ? words('entered') : null]" /></div>
                      <p class="line__stands">{{ told(row.state) }}<bdi v-if="row.by">{{ row.by }}</bdi></p>
                    </li>
                  </ul>
                </FirstFew>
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
