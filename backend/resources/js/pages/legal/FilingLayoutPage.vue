<script setup>
/*
 * One version of the layout an authority wants the file of a form in: whether documents may be made
 * in it, what stands where, and what such a file looks like.
 */
import { computed } from 'vue';
import FileStrip from '../../components/legal/filings/FileStrip.vue';
import LayoutFile from '../../components/legal/filings/LayoutFile.vue';
import LayoutPlaces from '../../components/legal/filings/LayoutPlaces.vue';
import LayoutPreview from '../../components/legal/filings/LayoutPreview.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PublishedFiles from '../../components/legal/filings/PublishedFiles.vue';
import PublishedStanding from '../../components/legal/filings/PublishedStanding.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import { filingForms, filingLayouts as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { inLocale } from '../../lib/bilingual.js';
import { inOrder, recordName, recordOf } from '../../lib/formLayout.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('layout');

const record = useCompanyResource(async (signal) => {
    const [{ data: one }, { data: vocabulary }] = await Promise.all([api.one(id.value, signal), filingForms.vocabulary(null, signal)]);

    return { data: { one, vocabulary } };
}, () => id.value);
const one = computed(() => record.data.value?.data.one ?? null);
const missing = computed(() => record.error.value?.status === 404);
const dialog = useDialog(() => record.load());

const mayChange = computed(() => one.value.may_change && auth.can('legal.manage_jurisdictions'));
const facts = computed(() => [
    { key: 'form', label: t('legal.filing.layouts.form'), value: inLocale(one.value, 'form', locale.value), to: { name: 'legal.filing.form', params: { form: one.value.form_definition_id } } },
    { key: 'kind', label: t('legal.filing.layouts.kind'), value: t(`legal.filing.layouts.kinds.${one.value.kind}`) },
]);

/** The file as one strip: by its positions where everything has one, and otherwise in the order things stand in it. */
const places = computed(() => inOrder(one.value).map((place, at) => ({
    key: one.value.kind === 'fixed' ? String(place.position) : one.value.kind === 'sheet' ? String(at + 1) : place.name ?? place.key,
    name: one.value.kind === 'xml' ? '' : place.name,
    width: one.value.kind === 'fixed' ? place.width : null,
    line: one.value.kind === 'fixed' && one.value.settings.records.length > 1 ? recordName(recordOf(one.value, place.record)) : null,
})));
</script>

<template>
  <LegalPage :title="inLocale(one, 'title', locale) ?? t('legal.filing.layouts.one')" :subtitle="one && t('legal.filing.versionOf', { n: one.version })">
    <StateBlock v-if="missing" state="empty" :title="t('legal.filing.layouts.notHere')" :body="t('legal.filing.published.notHere')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="6">
      <PublishedStanding kind="layouts" :one="one" :dialog="dialog" :facts="facts"><FileStrip v-if="places.length > 0" :places="places" /></PublishedStanding>
      <!-- A line of such a file is short and so is what holds for all of it: they share a row, and the records stand beside their places. -->
      <div class="parts" :class="{ 'parts--beside': one.kind === 'fixed' }">
        <LayoutPreview :one="one" />
        <LayoutFile :one="one" :may-change="mayChange" :dialog="dialog" />
        <LayoutPlaces :one="one" :vocabulary="record.data.value.data.vocabulary" :may-change="mayChange" :dialog="dialog" />
      </div>
      <PublishedFiles v-if="one.kind === 'xml'" kind="layouts" :one="one" :may-change="mayChange" :dialog="dialog" @changed="record.load()" />
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.parts { display: grid; gap: var(--frame-gap); min-inline-size: 0; }
.parts > * { min-inline-size: 0; }
@media (min-width: 1100px) {
    .parts--beside { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr); }
    .parts--beside > :nth-child(1), .parts--beside > :nth-child(4) { grid-column: span 2; }
    .parts--beside > :nth-child(3) { align-self: start; }
}
</style>
