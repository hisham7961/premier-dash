<script setup>
/* What could be better, said by a person. It comes filled in where the center saw it, and nothing begins until it is sent. */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BeginForm from '../../../components/enterprise/assure/BeginForm.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import ResourceState from '../../../components/ResourceState.vue';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useUnsaved } from '../../../composables/useUnsaved.js';

const { t } = useI18n();
const { query } = useRoute();
const router = useRouter();
const { scope } = useEnterpriseView();
const api = useEnterpriseApi();
const read = useEnterpriseResource((ask) => ask('/improvements/choices'));
const offered = computed(() => read.data.value?.data ?? null);
const known = (value, some) => (some.includes(value) ? value : '');
const held = computed(() => ({ title: String(query.title ?? ''), about: String(query.about ?? ''), kind: 'saving', cause: known(query.cause, offered.value.causes), area: known(query.area, offered.value.areas) }));

const form = ref(null);
const isKept = ref(false);
useUnsaved(() => !isKept.value && form.value?.changed() === true);
const done = ({ data }) => {
    isKept.value = true;
    router.push(`/enterprise/excellence/improvements/${data.id}?entity=${scope.value.id}`);
};
</script>

<template>
  <EnterprisePage :title="t('enterprise.assure.pages.begin')">
    <ResourceState :resource="read" :rows="8"><BeginForm v-if="offered" ref="form" :offered="offered" :held="held" :send="(body) => api.post('/improvements', body)" @done="done" /></ResourceState>
  </EnterprisePage>
</template>
