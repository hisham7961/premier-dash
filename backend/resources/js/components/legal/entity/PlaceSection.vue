<script setup>
/* The places a company works from. A branch is part of its company, and never a taxpayer of its own. */
import { computed } from 'vue';
import RecordRows from './RecordRows.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { placeRow } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useRecordActs } from '../../../composables/useRecordActs.js';

const { t } = useI18n();
const { may, words } = useEntityRecord();
const { dialog, addPlace, changePlace, closePlace, checkPlace } = useRecordActs();

const places = useAbout((entity, signal) => api.establishments(entity, { history: 1 }, signal));
const warehouses = computed(() => places.data.value?.meta?.warehouses ?? []);
const rows = (open) => (places.data.value?.data ?? []).filter((place) => place.is_open === open).map((place) => placeRow(place, words.value));
</script>

<template>
  <ResourceState :resource="places">
    <RecordRows :title="t('legal.record.place.titles')" :rows="rows(true)" :earlier="rows(false)" :empty="t('legal.record.place.none')">
      <template v-if="may.write" #actions>
        <UiButton size="sm" :loading="dialog.opening.value === 'add-place'" :aria-label="t('legal.record.addTo', { what: t('legal.record.place.titles') })" @click="addPlace(warehouses)">{{ t('legal.record.add') }}</UiButton>
      </template>
      <template v-if="may.write" #acts="{ row }">
        <UiButton v-if="!row.record.verified_at" size="sm" variant="primary" @click="checkPlace(row.record, row)">{{ t('legal.record.check.action') }}</UiButton>
        <UiButton size="sm" @click="changePlace(row.record, warehouses)">{{ t('legal.record.change') }}</UiButton>
        <UiButton size="sm" variant="ghost" @click="closePlace(row.record, row)">{{ t('legal.record.place.close') }}</UiButton>
      </template>
    </RecordRows>
  </ResourceState>
</template>
