<script setup>
/*
 * One version of an authority's taxonomy: whether documents may be written in it, its files, and
 * what each figure is called there. Another version begins with no names, whatever this one has.
 */
import { computed } from 'vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NamesJoined from '../../components/legal/filings/NamesJoined.vue';
import PublishedFiles from '../../components/legal/filings/PublishedFiles.vue';
import PublishedStanding from '../../components/legal/filings/PublishedStanding.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import TaxonomyNames from '../../components/legal/filings/TaxonomyNames.vue';
import { filingForms, taxonomies as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { inLocale } from '../../lib/bilingual.js';
import { nameOf, namesOf } from '../../lib/formDefinition.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('taxonomy');

const record = useCompanyResource(async (signal) => {
    const { data: one } = await api.one(id.value, signal);
    const { data: vocabulary } = await filingForms.vocabulary(one.authority_id, signal);

    return { data: { one, vocabulary } };
}, () => id.value);
const one = computed(() => record.data.value?.data.one ?? null);
const missing = computed(() => record.error.value?.status === 404);
const dialog = useDialog(() => record.load());

const mayChange = computed(() => one.value.may_change && auth.can('legal.manage_jurisdictions'));
const facts = computed(() => [{ key: 'entry', label: t('legal.filing.taxonomies.entry'), value: one.value.entry_point, mono: true }]);
/** The first names, for the drawing. All of them stand below with how each is written. */
const pairs = computed(() => {
    const names = namesOf(record.data.value.data.vocabulary, { t, locale: locale.value });

    return one.value.mappings.slice(0, 6).map((mapping) => ({ key: mapping.id, figure: nameOf(names, mapping.figure), name: mapping.concept_name }));
});
</script>

<template>
  <LegalPage :title="inLocale(one, 'title', locale) ?? t('legal.filing.taxonomies.one')" :subtitle="one && t('legal.filing.versionOf', { n: one.version })">
    <StateBlock v-if="missing" state="empty" :title="t('legal.filing.taxonomies.notHere')" :body="t('legal.filing.published.notHere')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="6">
      <PublishedStanding kind="taxonomies" :one="one" :dialog="dialog" :facts="facts"><NamesJoined v-if="pairs.length > 0" :pairs="pairs" /></PublishedStanding>
      <PublishedFiles kind="taxonomies" :one="one" :may-change="mayChange" :dialog="dialog" @changed="record.load()" />
      <TaxonomyNames :one="one" :vocabulary="record.data.value.data.vocabulary" :may-change="mayChange" :dialog="dialog" @changed="record.load()" />
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>
