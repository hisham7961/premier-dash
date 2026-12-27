<script setup>
/* One request of the center, for whoever is asked: what it is about in words, and the answer given in the same dialog as everywhere. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import WaitingChanges from '../../../components/legal/WaitingChanges.vue';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const word = (key) => t(`enterprise.tower.${key}`);
const { request } = useRoute().params;
const { scope } = useEnterpriseView();
const api = useEnterpriseApi();
const read = useEnterpriseResource((ask) => ask(`/tower/requests/${request}`));
const one = computed(() => read.data.value?.data ?? null);
const waiting = computed(() => read.data.value?.waiting ?? []);
const all = computed(() => `/enterprise?view=tower.decisions&entity=${scope.value.id}`);
const desk = {
    approval: (id) => api.get(`/tower/requests/${id}`),
    approveRequest: (id, said) => api.post(`/tower/requests/${id}/approval`, said),
    rejectRequest: (id, said) => api.post(`/tower/requests/${id}/refusal`, said),
    withdrawRequest: (id, said) => api.post(`/tower/requests/${id}/withdrawal`, said),
};
</script>

<template>
  <ResourceState v-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="one.operation_label ?? word('pages.request')">
    <WaitingChanges v-if="waiting.length > 0" :changes="waiting" :desk="desk" @changed="read.load()" />
    <StateBlock v-else state="empty" :title="word('answered')"><OpenableLink class="way" :to="all">{{ word('toWaiting') }}</OpenableLink></StateBlock>
  </EnterprisePage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 600; }
</style>
