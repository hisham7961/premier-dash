<script setup>
/* The people of the company who have a part in this office. Nobody is invited here and nobody is measured. */
import { computed, ref } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StandingMark from '../../../components/workforce/people/StandingMark.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { partOf, whoIs } from '../../../lib/workforce/colleagues.js';
import { useI18n } from '../../../i18n/index.js';
import { usePeopleActs } from '../../../composables/usePeopleActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.people.${key}`);
const past = ref(false);
const read = useWorkforceResource((ask) => ask('/people', past.value ? { former: 1 } : {}), { also: () => [past.value] });
const people = computed(() => (read.data.value?.data.people ?? []).map((one) => ({ ...one, who: whoIs(one) })));
const mayTakeIn = computed(() => read.data.value?.data.may.includes('take_in') ?? false);
const { dialog, takeIn } = usePeopleActs(() => read.load());
const columns = computed(() => [
    { key: 'name', label: word('name') }, { key: 'part', label: word('part') }, { key: 'manager', label: word('manager') },
    past.value ? { key: 'until', label: word('until') } : { key: 'stands', label: word('stands') },
]);
</script>

<template>
  <WorkforcePage :title="t('workforce.people.pages.people')" :subtitle="word('subtitle')">
    <template v-if="mayTakeIn" #actions><UiButton variant="primary" :loading="dialog.opening.value === 'take-in'" @click="takeIn()">{{ word('takeIn') }}</UiButton></template>
    <Register :label="t('workforce.people.pages.people')" :noun="past ? word('former') : t('workforce.people.pages.people')" :held="read.data.value ? people.length : null">
      <template #acts><UiButton size="sm" :aria-pressed="past" @click="past = !past">{{ word('past') }}</UiButton></template>
      <ResourceState :resource="read" :rows="5">
        <NothingYet v-if="people.length === 0" class="none" :text="word('none')" />
        <DataTable v-else :columns="columns" :rows="people">
          <template #cell-name="{ row }"><WhoLine :who="row.who" /></template>
          <template #cell-part="{ row }">{{ partOf(row, t) }}</template>
          <template #cell-manager="{ row }"><bdi>{{ inLocale(row.manager, 'name', locale) ?? t('workforce.parts.nobody') }}</bdi></template>
          <template #cell-stands="{ row }"><StandingMark :one="row" /></template>
          <template #cell-until="{ row }">{{ formatDate(row.until_on, locale) }}</template>
        </DataTable>
      </ResourceState>
    </Register>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.none { background: none; }
</style>
