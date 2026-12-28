<script setup>
/*
 * What happened to one legal entity, in one line of days: what was asked, written, decided, filed
 * and put on file, each read from the record that holds it.
 *
 * A line the reader may no longer read keeps its day and its kind and says so. Left out, it would
 * read as a day on which nothing happened.
 */
import { computed, useId } from 'vue';
import DataTable from '../../components/DataTable.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import WorkspaceTabs from '../../components/legal/workspace/WorkspaceTabs.vue';
import { legalWorkspace as api } from '../../api/endpoints.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { said } from '../../lib/legalDuty.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const id = useId();
const list = useLegalList(
    (entity, { kind, ...asked }, signal) => api.history(entity, { ...asked, ...(kind ? { kinds: [kind] } : {}) }, signal),
    ['kind', 'from', 'to'],
);
const { rows, meta, filters, resource } = list;

const words = (key, values) => t(`legal.workspace.history.${key}`, values);
const told = (one) => said(one, locale.value);
const count = (value) => formatNumber(value, { locale: locale.value });

const kinds = computed(() => (meta.value?.kinds ?? []).map((kind) => ({ value: kind.key, label: t('legal.workspace.review.counted', { what: told(kind), n: count(kind.count) }) })));
const columns = computed(() => [
    { key: 'on', label: words('day'), nowrap: true },
    { key: 'what', label: words('what'), primary: true },
    { key: 'title', label: words('about') },
    { key: 'state', label: words('state') },
    { key: 'by', label: words('by') },
]);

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
    <PageSection :title="words('title')" :subtitle="words('body')">
      <FilterBar>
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

      <ResourceState :resource="resource" :rows="6">
        <StateBlock
          v-if="rows.length === 0"
          state="empty"
          :title="words(list.narrowed() > 0 ? 'noneOfThese' : 'none')"
          :body="list.narrowed() > 0 ? '' : words('noneBody')"
          :retryable="false"
        >
          <UiButton v-if="list.narrowed() > 0" size="sm" variant="secondary" @click="list.clear()">{{ t('legal.frame.clearFilters') }}</UiButton>
        </StateBlock>
        <template v-else>
          <div class="frame">
            <DataTable :columns="columns" :rows="rows" row-key="key">
              <template #cell-on="{ row }">
                <span class="day">{{ formatDate(row.on, locale) }}</span>
                <span v-if="row.day_is === 'recorded'" class="quiet">{{ words('entered') }}</span>
              </template>
              <template #cell-what="{ row }">{{ told(row.what) }}</template>
              <template #cell-title="{ row }">
                <router-link v-if="row.href && !row.withheld" :to="row.href" class="open"><bdi>{{ about(row) }}</bdi></router-link>
                <span v-else :class="{ quiet: row.withheld || row.masked || !row.title }"><bdi>{{ about(row) }}</bdi></span>
                <span v-if="row.detail" class="quiet">{{ isolateFigures(told(row.detail)) }}</span>
              </template>
              <template #cell-state="{ row }">{{ told(row.state) ?? '—' }}</template>
            </DataTable>
          </div>
          <TablePager v-if="meta.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
        </template>
        <ListNotes :notes="notes" />
      </ResourceState>
    </PageSection>
  </LegalPage>
</template>

<style scoped>
.frame { background: var(--surface); border-radius: var(--radius-lg); overflow: hidden; }
.open { color: var(--brand-ink); text-decoration-line: underline; }
.open:hover, .open:focus-visible { text-decoration: underline; }
.quiet { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 640px) {
    .frame { background: none; border: 0; border-radius: 0; overflow: visible; }
}
</style>
