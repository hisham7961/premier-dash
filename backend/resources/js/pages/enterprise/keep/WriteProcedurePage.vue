<script setup>
/* A procedure is written: a new one, another version of one, or its draft. It rules nothing until somebody else said yes, and the form says so beside its button. */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import ResourceState from '../../../components/ResourceState.vue';
import WriteProcedure from '../../../components/enterprise/keep/WriteProcedure.vue';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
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

const now = computed(() => one.value?.versions.find(({ standing }) => standing === 'in_force') ?? null);
const held = computed(() => {
    if (from.value === null) return { kind: 'procedure' };
    const its = from.value;

    // The steps that were left out most are the first to look at again: they stand in the draft as they are, and beside them how often.
    return { title: its.title, summary: its.summary, text: its.text, legal_document_id: its.paper?.title ? its.paper.id : null, because: draft.value ? its.because : '', steps: its.steps };
});
const form = ref(null);
const isKept = ref(false);
useUnsaved(() => !isKept.value && form.value?.changed() === true);
const send = (body) => {
    if (!id) return api.post('/procedures', body);

    return draft.value ? api.put(`/procedures/${id}/draft`, { ...body, lock_version: draft.value.lock_version }) : api.post(`/procedures/${id}/versions`, body);
};
const done = ({ data }) => {
    isKept.value = true;
    router.push({ path: `/enterprise/excellence/procedures/${data.id}`, query: { entity: scope.value?.id } });
};
const title = computed(() => (id ? word(draft.value ? 'changeDraft' : 'newVersion') : t('enterprise.keep.pages.write')));
</script>

<template>
  <EnterprisePage :title="title" :whose="one?.title ?? null">
    <ResourceState :resource="read" :rows="8">
      <WriteProcedure v-if="offered" ref="form" :label="title" :offered="offered" :held="held" :is-version="id !== null" :now="now" :followed="one?.followed ?? null" :send="send" @done="done" />
    </ResourceState>
  </EnterprisePage>
</template>
