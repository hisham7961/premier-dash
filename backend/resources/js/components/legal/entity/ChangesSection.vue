<script setup>
/*
 * Everything that was written in a company's record, the latest first: what each particular says now
 * and what it said before, who wrote it down, why, and the paper it was read from.
 *
 * The list is long for a company that has been here for years, so it is read a page at a time and
 * narrowed to one part of the record.
 */
import { computed, ref, watch } from 'vue';
import FactList from '../FactList.vue';
import OpeningRows from '../OpeningRows.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import TablePager from '../../TablePager.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import OpenableLink from '../OpenableLink.vue';
import { changeRow, dayBefore, nameOf } from '../../../lib/entityWords.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { today } from '../../../lib/legalRisk.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const { entityId } = useEntityRecord();

const asked = ref({ subject: '', page: 1, per_page: 25 });
const changes = useAbout((entity, signal) => api.changes(entity, asked.value, signal));
watch(asked, () => changes.load());

const meta = computed(() => changes.data.value.meta);
const rows = computed(() => changes.data.value.data.map((change) => ({
    ...changeRow(change, { t, tn, locale: locale.value }),
    act: change.caused_by_act_id,
    // Until a change took effect the record said what it said before, and that is a page of its own.
    before: change.effective_on && change.effective_on <= today() ? dayBefore(change.effective_on) : null,
})));
const parts = computed(() => [
    { value: '', label: t('legal.changes.every') },
    ...meta.value.subjects.map((one) => ({ value: one.key, label: `${nameOf(one, locale.value)} (${formatNumber(one.count, { locale: locale.value })})` })),
]);
</script>

<template>
  <PageSection :title="t('legal.changes.title')" :subtitle="t('legal.changes.body')">
    <ResourceState :resource="changes" :rows="4">
      <UiField v-if="meta.subjects.length > 1" for-id="changes-part" :label="t('legal.changes.part')" class="changes__part">
        <UiSelect id="changes-part" :model-value="asked.subject" :options="parts" @update:model-value="asked = { ...asked, subject: $event, page: 1 }" />
      </UiField>
      <p v-if="rows.length === 0" class="changes__none">{{ t('legal.changes.none') }}</p>
      <OpeningRows v-else v-slot="{ row }" :rows="rows">
        <FactList :facts="row.facts" />
        <p v-if="row.act || row.before" class="changes__go">
          <OpenableLink v-if="row.act" :to="{ name: 'legal.decision', params: { act: row.act }, query: { entity: entityId } }">{{ t('legal.changes.decision') }}</OpenableLink>
          <OpenableLink v-if="row.before" :to="{ name: 'legal.entity-day', params: { entity: entityId, day: row.before } }">{{ t('legal.changes.dayBefore', { on: formatDate(row.before, locale) }) }}</OpenableLink>
        </p>
      </OpeningRows>
      <TablePager v-if="meta.last_page > 1" :meta="meta" @page="asked = { ...asked, page: $event }" @per-page="asked = { ...asked, page: 1, per_page: $event }" />
    </ResourceState>
  </PageSection>
</template>

<style scoped>
.changes__part { max-width: 20rem; margin-block-end: var(--space-3); }
.changes__none { margin: 0; padding: var(--space-3) var(--space-4); border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.changes__go { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-2) 0 0; font-size: var(--type-1); font-weight: 500; }
.changes__go a { color: var(--brand-ink); text-decoration-line: underline; }
</style>
