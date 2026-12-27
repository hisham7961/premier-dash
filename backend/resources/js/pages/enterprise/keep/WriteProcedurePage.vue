<script setup>
/* A procedure is written: a new one, another version of one, or its draft. It rules nothing until somebody else said yes. */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import PlainForm from '../../../components/legal/PlainForm.vue';
import ResourceState from '../../../components/ResourceState.vue';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useProcedureForm } from '../../../components/enterprise/keep/useProcedureForm.js';
import { useUnsaved } from '../../../composables/useUnsaved.js';

const { t } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const { params } = useRoute();
const router = useRouter();
const { scope } = useEnterpriseView();
const api = useEnterpriseApi();
const id = params.procedure ?? null;
const read = useEnterpriseResource(async (ask) => {
    const [{ data: offered }, its] = await Promise.all([ask('/procedures/choices'), id ? ask(`/procedures/${id}`) : null]);

    return { offered, one: its?.data ?? null };
});
const offered = computed(() => read.data.value?.offered ?? null);
const one = computed(() => read.data.value?.one ?? null);
const draft = computed(() => one.value?.versions.find(({ standing }) => standing === 'draft') ?? null);
const from = computed(() => draft.value ?? one.value?.versions.find((its) => its.id === one.value.holds) ?? one.value?.versions[0] ?? null);

const { about, says, kinds } = useProcedureForm();
const fields = computed(() => [...(id ? [] : [{ key: 'kind', type: 'choice', label: word('kind'), required: true, options: kinds() }]), ...says(offered.value), ...(id ? [] : about(offered.value))]);
const held = computed(() => {
    if (from.value === null) return { kind: 'procedure' };
    const its = from.value;

    return {
        title: its.title, summary: its.summary, text: its.text, legal_document_id: its.paper?.title ? its.paper.id : null, because: draft.value ? its.because : '',
        // The steps that were left out most are the first to look at again: they stand in the draft as they are.
        steps: its.steps,
    };
});
const form = ref(null);
const isKept = ref(false);
useUnsaved(() => !isKept.value && form.value?.changed() === true);
const send = async (body) => {
    const said = { needs: [], steps: [], ...body, steps: (body.steps ?? []).map((step) => ({ ...step, is_must: step.is_must !== false && step.is_must !== 'no' })) };
    if (!id) return api.post('/procedures', said);

    return draft.value ? api.put(`/procedures/${id}/draft`, { ...said, lock_version: draft.value.lock_version }) : api.post(`/procedures/${id}/versions`, said);
};
const done = ({ data }) => {
    isKept.value = true;
    router.push({ path: `/enterprise/excellence/procedures/${data.id}`, query: { entity: scope.value?.id } });
};
const title = computed(() => (id ? word(draft.value ? 'changeDraft' : 'newVersion') : t('enterprise.keep.pages.write')));
</script>

<template>
  <EnterprisePage :title="title" :subtitle="word('writeSays')" :whose="one?.title ?? null">
    <ResourceState :resource="read" :rows="8">
      <PlainForm v-if="offered" ref="form" :action="word('keepDraft')" :fields="fields" :held="held" :send="send" :said="word('draftKept')" @done="done" />
    </ResourceState>
  </EnterprisePage>
</template>
