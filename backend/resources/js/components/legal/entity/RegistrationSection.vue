<script setup>
/* What a company is registered for, with whom, and since when. */
import { computed } from 'vue';
import RecordRows from './RecordRows.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { registrationRow } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useRecordActs } from '../../../composables/useRecordActs.js';

const { t } = useI18n();
const { may, words } = useEntityRecord();
const { dialog, addRegistration, changeRegistration, checkRegistration } = useRecordActs();

const registrations = useAbout((entity, signal) => api.registrations(entity, { history: 1 }, signal));
const isOver = ({ status, effective_to: to }) => ['deregistered', 'expired'].includes(status) || (to !== null && to < words.value.today);
const all = computed(() => registrations.data.value?.data ?? []);
const rows = (over) => all.value.filter((row) => isOver(row) === over).map((row) => registrationRow(row, words.value));
</script>

<template>
  <ResourceState :resource="registrations">
    <RecordRows :title="t('legal.record.registration.titles')" :rows="rows(false)" :earlier="rows(true)" :empty="t('legal.record.registration.none')">
      <template v-if="may.write" #actions>
        <UiButton size="sm" :loading="dialog.opening.value === 'add-registration'" :aria-label="t('legal.record.addTo', { what: t('legal.record.registration.titles') })" @click="addRegistration">{{ t('legal.record.add') }}</UiButton>
      </template>
      <template v-if="may.write" #acts="{ row }">
        <UiButton v-if="!row.record.verified_at" size="sm" variant="primary" @click="checkRegistration(row.record)">{{ t('legal.record.check.action') }}</UiButton>
        <UiButton size="sm" @click="changeRegistration(row.record)">{{ t('legal.record.change') }}</UiButton>
      </template>
    </RecordRows>
  </ResourceState>
</template>
