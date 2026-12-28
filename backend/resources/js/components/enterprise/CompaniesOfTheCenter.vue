<script setup>
/* Every company this reader has, where the center stands for it, and how many systems it was given. */
import { computed } from 'vue';
import DataTable from '../DataTable.vue';
import PageSection from '../PageSection.vue';
import StatusChip from '../StatusChip.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The companies of the store. */
    companies: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const STATES = { on: ['positive', 'on'], stopped: ['warning', 'stopped'], off: ['neutral', 'off'] };

const columns = computed(() => [
    { key: 'company', label: t('strategy.web.settings.company') },
    { key: 'state', label: t('strategy.web.settings.state') },
    // What is closed to this reader says nothing of its systems, which is not the same as none.
    { key: 'systems', label: t('enterprise.base.pages.integrations'), nothing: (row) => row.systems === null },
]);
/** What was given to a company, and how much of it stands behind an active account: only that can be read. */
const systemsOf = ({ sources, sources_active: active }) => {
    if (sources === null) return null;
    if (sources === 0) return t('enterprise.base.tower.noSource');

    return tn('enterprise.base.tower.sources', sources, { active: active > 0 ? tn('enterprise.base.tower.active', active) : t('enterprise.base.tower.noneActive') });
};
const rows = computed(() => props.companies.map((one) => {
    const [tone, word] = STATES[one.state] ?? ['neutral', 'locked'];

    return {
        id: one.id, tone, company: asWritten(inLocale(one, 'name', locale.value)), state: t(`enterprise.base.tower.${word}`),
        systems: systemsOf(one),
    };
}));
</script>

<template>
  <PageSection v-if="rows.length > 0" framed :title="t('enterprise.base.tower.companies')">
    <DataTable :columns="columns" :rows="rows" state="ready">
      <template #cell-company="{ row }"><bdi>{{ row.company }}</bdi></template>
      <template #cell-state="{ row }"><StatusChip :tone="row.tone" :label="row.state" /></template>
    </DataTable>
  </PageSection>
</template>
