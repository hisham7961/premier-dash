<script setup>
/* One paper on a page of its own, as it reads beside its list: `PaperRead`. */
import { computed } from 'vue';
import PaperRead from '../../../components/workforce/academy/PaperRead.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { useI18n } from '../../../i18n/index.js';
import { useRoute, useRouter } from 'vue-router';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t } = useI18n();
const word = (key) => t(`workforce.academy.papers.${key}`);
const router = useRouter();
const id = Number(useRoute().params.material);
const read = useWorkforceResource((ask) => ask(`/academy/materials/${id}`));
const paper = computed(() => read.data.value?.data ?? null);
/** A newer version is a paper of its own, and opens on its own page. */
const done = (now) => (now.id === id ? read.load() : router.push(`/workforce/academy/materials/${now.id}`));
useWhileUnderWay(() => ['being_read', 'awaits_a_scan'].includes(paper.value?.proposed?.state.key), () => read.again());
</script>

<template>
  <WorkforcePage :title="paper?.title ?? t('workforce.academy.pages.material')">
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')"><PaperRead v-if="paper" :paper="paper" @done="done" /></RecordState>
  </WorkforcePage>
</template>
