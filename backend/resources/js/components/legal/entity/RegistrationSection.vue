<script setup>
/*
 * What a company is registered for, with whom, and since when.
 *
 * A registration for a tax is on the list for everybody, and which one it is only for whoever may see
 * them. Keeping those is a permission of its own, and what would change one waits for somebody else.
 */
import { computed, watch } from 'vue';
import RecordRows from './RecordRows.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import WaitingChanges from '../WaitingChanges.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { registrationRow } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useRecordActs } from '../../../composables/useRecordActs.js';

/** `waiting`: the changes that were asked for and hold nothing yet, for the page to say so above. */
const emit = defineEmits(['waiting']);

const { t } = useI18n();
const { words, changed } = useEntityRecord();
const { dialog, addRegistration, changeRegistration, checkRegistration } = useRecordActs();

const registrations = useAbout((entity, signal) => api.registrations(entity, { history: 1 }, signal));
const meta = computed(() => registrations.data.value?.meta ?? {});
watch(meta, ({ waiting }) => emit('waiting', waiting ?? []), { immediate: true });
const isOver = ({ status, effective_to: to }) => ['deregistered', 'expired'].includes(status) || (Boolean(to) && to < words.value.today);
const all = computed(() => registrations.data.value?.data ?? []);
const rows = (over) => all.value.filter((row) => isOver(row) === over).map((row) => registrationRow(row, words.value));

/** Of which kinds the reader keeps the record: those for a tax, the others, or both. */
const keeps = computed(() => ({ taxes: meta.value.may?.keep_taxes === true, others: meta.value.may?.keep === true }));
const mayAdd = computed(() => keeps.value.taxes || keeps.value.others);
const add = () => addRegistration((kind) => keeps.value[(meta.value.taxes ?? []).includes(kind) ? 'taxes' : 'others']);
const mayChange = ({ record }) => !record.masked && keeps.value[record.is_tax ? 'taxes' : 'others'];
</script>

<template>
  <ResourceState :resource="registrations">
    <RecordRows :title="t('legal.record.registration.titles')" :rows="rows(false)" :earlier="rows(true)" :empty="t('legal.record.registration.none')">
      <template v-if="mayAdd" #actions>
        <UiButton size="sm" :loading="dialog.opening.value === 'add-registration'" :aria-label="t('legal.record.addTo', { what: t('legal.record.registration.titles') })" @click="add">{{ t('legal.record.add') }}</UiButton>
      </template>
      <template v-if="mayAdd" #acts="{ row }">
        <template v-if="mayChange(row)">
          <UiButton v-if="!row.record.verified_at" size="sm" variant="primary" @click="checkRegistration(row.record, row)">{{ t('legal.record.check.action') }}</UiButton>
          <UiButton size="sm" @click="changeRegistration(row.record)">{{ t('legal.record.change') }}</UiButton>
        </template>
      </template>
    </RecordRows>
    <WaitingChanges id="waiting" :changes="meta.waiting" @changed="changed" />
  </ResourceState>
</template>
