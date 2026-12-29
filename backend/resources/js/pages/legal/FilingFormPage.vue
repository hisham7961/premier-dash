<script setup>
/* One version of an authority's form: whether filings may use it, what fills each field, and how its file is laid out where the authority says. */
import { computed } from 'vue';
import FormDescription from '../../components/legal/filings/FormDescription.vue';
import FormLayouts from '../../components/legal/filings/FormLayouts.vue';
import FormMap from '../../components/legal/filings/FormMap.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PublishedStanding from '../../components/legal/filings/PublishedStanding.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import { filingForms as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { inLocale } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const id = useRecordId('form');

const record = useCompanyResource(async (signal) => {
    const [{ data: one }, { data: vocabulary }] = await Promise.all([api.one(id.value, signal), api.vocabulary(null, signal)]);

    return { data: { one, vocabulary } };
}, () => id.value);
const one = computed(() => record.data.value?.data.one ?? null);
const missing = computed(() => record.error.value?.status === 404);
const dialog = useDialog(() => record.load());

const fields = computed(() => one.value.fields.map((field) => ({ key: field.key, source: field.source, label: inLocale(field, 'label', locale.value), section: inLocale(field, 'section', locale.value) })));
/** A field nothing fills does not keep a form from being approved. It keeps every filing on it open. */
const notes = computed(() => {
    const open = one.value.fields.filter(({ source }) => source === 'none').length;

    return open > 0 ? [tn('legal.filing.forms.unfilled', open)] : [];
});
</script>

<template>
  <LegalPage :title="inLocale(one, 'title', locale) ?? t('legal.filing.form')" :subtitle="one && t('legal.filing.versionOf', { n: one.version })">
    <StateBlock v-if="missing" state="empty" :title="t('legal.filing.forms.notHere')" :body="t('legal.filing.published.notHere')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="6">
      <PublishedStanding kind="forms" :one="one" :dialog="dialog" :notes="notes"><FormMap v-if="fields.length > 0" :fields="fields" /></PublishedStanding>
      <FormDescription :one="one" :vocabulary="record.data.value.data.vocabulary" :dialog="dialog" />
      <FormLayouts :form="one" :dialog="dialog" />
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>
