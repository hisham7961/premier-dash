<script setup>
/* The papers an office teaches from, and how far each is: to be read, to be approved, in use, or over. */
import { computed } from 'vue';
import AcademyTabs from '../../../components/workforce/academy/AcademyTabs.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NarrowBy from '../../../components/workforce/academy/NarrowBy.vue';
import PaperRow from '../../../components/workforce/academy/PaperRow.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { useAcademyChoices } from '../../../composables/useAcademyChoices.js';
import { useI18n } from '../../../i18n/index.js';
import { usePaperActs } from '../../../composables/usePaperActs.js';
import { useRouter } from 'vue-router';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t } = useI18n();
const router = useRouter();
const list = useWorkforceList((ask, params) => ask('/academy/materials', params), ['state', 'kind']);
const { dialog, add } = usePaperActs(({ data }) => router.push(`/workforce/academy/materials/${data.id}`));
const { choicesOf } = useAcademyChoices();
const by = computed(() => [
    { key: 'state', label: t('workforce.academy.state'), any: t('workforce.academy.anyState'), options: choicesOf('states') },
    { key: 'kind', label: t('workforce.academy.kind'), any: t('workforce.academy.anyKind'), options: choicesOf('material_kinds') },
]);
</script>

<template>
  <WorkforcePage :title="t('workforce.academy.pages.academy')" :subtitle="t('workforce.academy.papers.subtitle')">
    <template v-if="list.meta.value?.may?.teach" #actions><UiButton variant="primary" :loading="dialog.opening.value === 'add'" @click="add()">{{ t('workforce.academy.papers.add') }}</UiButton></template>
    <AcademyTabs />
    <NarrowBy :by="by" :list="list" />
    <WorkforceRegion :title="t('workforce.academy.pages.materials')" quiet framed :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="list.isNarrowed.value ? t('workforce.academy.nothingFits') : t('workforce.academy.papers.none')">
      <template v-if="list.isNarrowed.value" #empty><UiButton size="sm" @click="list.clear()">{{ t('workforce.academy.clear') }}</UiButton></template>
      <ul class="rows"><PaperRow v-for="paper in list.rows.value" :key="paper.id" :paper="paper" /></ul>
      <TablePager :meta="list.meta.value" :per-page-options="[25, 50]" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.rows { list-style: none; margin: 0; padding: 0; }
</style>
