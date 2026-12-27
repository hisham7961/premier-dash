<script setup>
/* Who may do what in the center for this company, as each right would be asked of them now. It is given and taken where people are administered. */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useEnterpriseStore } from '../../../stores/enterprise.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.holders.${key}`, values);
const store = useEnterpriseStore();
const holders = useEnterpriseResource((ask) => ask('/holders'));
const rows = computed(() => holders.data.value.data.rights.map((one) => ({ ...one, id: one.key })));
const names = (people) => formatList(people.map((one) => (one.is_from_outside ? `${asWritten(one.name)} (${word('outside')})` : asWritten(one.name))), locale.value);
const columns = computed(() => [{ key: 'name', label: word('right'), primary: true }, { key: 'people', label: word('people') }]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.holders')" :subtitle="word('subtitle', { company: asWritten(inLocale(store.company, 'name', locale)) })">
    <template #actions><OpenableLink class="to" to="/admin/permissions">{{ word('open') }}</OpenableLink></template>
    <ResourceState :resource="holders" :rows="10">
      <PageSection :title="word('owners')" :subtitle="word('ownersSay')"><p class="owners">{{ names(holders.data.value.data.owners) }}</p></PageSection>
      <PageSection :title="word('right')" quiet framed>
        <DataTable :columns="columns" :rows="rows">
          <template #cell-name="{ row }"><span class="name">{{ inLanguage(locale, row.name, row.name_ar) }}</span> <StatusChip v-if="row.is_sensitive" tone="warning" :label="word('sensitive')" /><span class="quiet">{{ inLanguage(locale, row.says, row.says_ar) }}</span></template>
          <template #cell-people="{ row }"><span v-if="row.people.length > 0">{{ names(row.people) }}</span><span v-else class="none">{{ word('nobody') }}</span></template>
        </DataTable>
      </PageSection>
    </ResourceState>
  </EnterprisePage>
</template>

<style scoped>
.to { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.owners { margin: 0; font-size: var(--type-1); }
.name { font-weight: 500; }
.quiet { display: block; max-width: 64ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.none { color: var(--text-muted); }
</style>
