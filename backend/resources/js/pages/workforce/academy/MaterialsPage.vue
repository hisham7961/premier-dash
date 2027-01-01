<script setup>
/*
 * The papers an office teaches from, and how far each is: to be read, to be approved, in use, or over. The list stands beside the
 * paper that is read, so that one after another is confirmed without going back and forth.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import AcademyTabs from '../../../components/workforce/academy/AcademyTabs.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ListAndReading from '../../../components/layout/ListAndReading.vue';
import NarrowBy from '../../../components/workforce/academy/NarrowBy.vue';
import PaperRead from '../../../components/workforce/academy/PaperRead.vue';
import PaperRow from '../../../components/workforce/academy/PaperRow.vue';
import ResourceState from '../../../components/ResourceState.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { useAcademyChoices } from '../../../composables/useAcademyChoices.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useMayHere } from '../../../composables/useMayHere.js';
import { usePaperActs } from '../../../composables/usePaperActs.js';
import { useInAddress } from '../../../composables/useInAddress.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t } = useI18n();
const router = useRouter();
const opens = useOpenable();
const open = useInAddress('open');
const list = useWorkforceList((ask, params) => ask('/academy/materials', params), ['state', 'kind']);
const isLeftOut = () => list.isNarrowed.value || list.meta.value?.current_page > 1;
const { may, waits } = useMayHere(list.resource, () => list.meta.value?.may?.teach, 'workforce.train');
const { dialog, add } = usePaperActs(({ data }) => changed(data));
/** The paper beside the list is asked for by itself: the list holds no words of it. */
const shown = ref(null);
const read = useWorkforceResource((ask) => (shown.value === null ? Promise.resolve(null) : ask(`/academy/materials/${shown.value}`)), { also: () => [shown.value] });
const paper = computed(() => (String(read.data.value?.data.id) === String(shown.value) ? read.data.value.data : null));
useWhileUnderWay(() => ['being_read', 'awaits_a_scan'].includes(paper.value?.proposed?.state.key), () => read.again());
/** What was done moves the row as well; one that is new is opened. */
function changed(now) {
    list.resource.load();
    if (String(now.id) === String(shown.value)) read.load();
    // A filter or a later page would leave it out of the list: then it opens on its own page.
    else if (isLeftOut() && opens(`/workforce/academy/materials/${now.id}`)) router.push(`/workforce/academy/materials/${now.id}`);
    else open.value = now.id;
}
const { choicesOf } = useAcademyChoices();
const by = computed(() => [
    { key: 'state', label: t('workforce.academy.state'), any: t('workforce.academy.anyState'), options: choicesOf('states') },
    { key: 'kind', label: t('workforce.academy.kind'), any: t('workforce.academy.anyKind'), options: choicesOf('material_kinds') },
]);
</script>

<template>
  <WorkforcePage :title="t('workforce.academy.pages.academy')" :subtitle="t('workforce.academy.papers.subtitle')">
    <template v-if="may" #actions><UiButton variant="primary" :disabled="waits" :loading="dialog.opening.value === 'add'" @click="add()">{{ t('workforce.academy.papers.add') }}</UiButton></template>
    <AcademyTabs><NarrowBy :by="by" :list="list" /></AcademyTabs>
    <WorkforceRegion :title="t('workforce.academy.pages.materials')" plain quiet :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="list.isNarrowed.value ? t('workforce.academy.nothingFits') : t('workforce.academy.papers.none')">
      <template v-if="list.isNarrowed.value" #empty><UiButton size="sm" @click="list.clear()">{{ t('workforce.academy.clear') }}</UiButton></template>
      <ListAndReading v-model:chosen="open" :items="list.rows.value" :label="t('workforce.academy.pages.materials')" :name-of="(one) => one.title" @reading="(id) => { shown = id; }">
        <template #item="{ item }"><PaperRow :paper="item" /></template>
        <template #reading><ResourceState :resource="read" :rows="6"><PaperRead v-if="paper" :key="paper.id" :paper="paper" beside @done="changed" /></ResourceState></template>
        <template v-if="list.meta.value?.last_page > 1" #foot><TablePager :meta="list.meta.value" :per-page-options="[25, 50]" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" /></template>
      </ListAndReading>
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>
