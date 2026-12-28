<script setup>
/*
 * The papers of a case that only some people may know of: marking one, and lifting it.
 *
 * Drawn only for somebody who may read them. To anybody else the section itself would say that
 * there is something here.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import DataTable from '../../DataTable.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { cases as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useEntityResource } from '../../../composables/useLegalScope.js';
import { useResource } from '../../../composables/useResource.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, nameIn, titleOf } from '../../../lib/legalRisk.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useUiStore } from '../../../stores/ui.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const mayMark = computed(() => useAuthStore().can('legal.manage_documents'));

const papers = useEntityResource((entity, signal) => api.papers(entity, props.one.id, signal), () => props.one.id);
const documents = useResource((signal) => api.documents(props.one.legal_entity_id, signal));
const rows = computed(() => papers.data.value?.data ?? []);

const marking = ref(false);
const lifting = ref(null);

function mark() {
    marking.value = true;
    documents.load();
}

function isMarked({ data }) {
    if (data?.redacted_copies_marked > 0) useUiStore().toast(isolateFigures(t('legal.case.papers.copiesToo', { count: data.redacted_copies_marked })), 'success');

    return papers.load();
}

const columns = computed(() => [
    { key: 'title', label: t('legal.case.papers.paper'), primary: true, prose: true },
    { key: 'kind', label: t('legal.case.papers.kind') },
    { key: 'marked', label: t('legal.case.papers.marked') },
    ...(mayMark.value ? [{ key: 'act', label: '' }] : []),
]);

const named = (row) => titleOf(row, locale.value) ?? t('legal.risk.titleWithheld');

const markFields = computed(() => [
    {
        key: 'document',
        type: 'choice',
        label: t('legal.case.papers.choose'),
        options: (documents.data.value?.data ?? []).filter(({ id }) => !rows.value.some((row) => row.id === id)).map((row) => ({ value: row.id, label: named(row) })),
        required: true,
        wide: true,
    },
    { key: 'reason', type: 'long', label: t('legal.case.papers.reason'), required: true },
]);
const liftFields = computed(() => [{ key: 'reason', type: 'long', label: t('legal.case.papers.liftReason'), required: true }]);
</script>

<template>
  <PageSection :title="t('legal.case.papers.title')" :subtitle="t('legal.case.papers.note')" :framed="rows.length > 0">
    <template v-if="mayMark" #actions>
      <UiButton variant="secondary" size="sm" @click="mark">{{ t('legal.case.papers.mark') }}</UiButton>
    </template>
    <ResourceState :resource="papers" :rows="2">
      <p v-if="rows.length === 0" class="none">{{ t('legal.case.papers.none') }}</p>
      <DataTable v-else :columns="columns" :rows="rows">
        <template #cell-title="{ row }">
          <span class="paper">{{ nameIn(named(row)) }}</span>
          <span v-if="row.is_redacted_copy" class="paper__why">{{ t('legal.room.paper.redacted') }}</span>
          <span v-if="row.privilege_reason" class="paper__why">{{ nameIn(row.privilege_reason) }}</span>
        </template>
        <template #cell-kind="{ row }">{{ inLanguage(locale, row.classification_label, row.classification_label_ar) }}</template>
        <template #cell-marked="{ row }">{{ isolateFigures(t('legal.case.papers.markedBy', { name: nameIn(row.privileged_by), date: formatDate(row.privileged_at, locale) })) }}</template>
        <template #cell-act="{ row }"><button type="button" class="lift" @click="lifting = row">{{ t('legal.case.papers.lift') }}</button></template>
      </DataTable>
    </ResourceState>

    <ActForm
      :open="marking"
      :title="t('legal.case.papers.mark')"
      :action="t('legal.case.papers.marking')"
      :body="t('legal.case.papers.markBody')"
      :fields="markFields"
      :send="({ document, ...body }) => api.markPaper(one.legal_entity_id, document ?? 0, { ...body, legal_case_id: one.id })"
      @close="marking = false"
      @done="isMarked"
    />
    <ActForm
      :open="lifting !== null"
      :title="t('legal.case.papers.liftTitle')"
      :action="t('legal.case.papers.lift')"
      :body="t('legal.case.papers.liftBody')"
      :fields="liftFields"
      :send="(body) => api.liftPaper(one.legal_entity_id, lifting.id, body)"
      @close="lifting = null"
      @done="papers.load()"
    />
  </PageSection>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.paper { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.paper__why { display: block; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-muted); }
.lift { padding: 0; font: inherit; font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.lift:hover { text-decoration: underline; }
</style>
