<script setup>
/* Where an approved budget is going: beside what happened and what is bound, with the months ahead. Kept with its day, and never in its place. */
import { computed } from 'vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewBlock from '../../../components/enterprise/ViewBlock.vue';
import { usePlanningWords } from '../../../lib/enterprise/planning.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';

const props = defineProps({ version: { type: [Number, String], required: true } });
const { word, span } = usePlanningWords();
const api = useEnterpriseApi();
const at = computed(() => `/budgets/${props.version}/outlooks`);
const answer = useEnterpriseResource((ask) => ask(at.value));
const told = computed(() => answer.data.value?.data);
const mayKeep = computed(() => answer.data.value?.meta?.may_keep === true);
const dialog = useDialog(answer.load);
const keep = () => dialog.ask({
    title: word('keepTitle'), action: word('keep'), body: word('keepMeans'), said: word('kept'), after: answer.load,
    fields: [
        ...told.value.open.map(({ start, end }) => ({ key: start, type: 'number', label: word('seenFor', { period: span([start, end].map((one) => one.slice(0, 7))) }) })),
        { key: 'why', type: 'long', label: word('why'), wide: true },
    ],
    send: ({ why, ...typed }) => api.post(at.value, { why: why || null, amounts: Object.entries(typed).filter(([, amount]) => amount !== '' && amount !== null && amount !== undefined).map(([start, amount]) => ({ start, amount: String(amount) })) }),
});
</script>

<template>
  <PageSection :title="word('goes')" :subtitle="word('goesMeans')">
    <template v-if="mayKeep" #actions><UiButton variant="secondary" @click="keep">{{ word('keep') }}</UiButton></template>
    <ResourceState :resource="answer" :rows="4">
      <div v-if="told" class="parts"><ViewBlock v-for="block in told.blocks" :key="block.key" :block="block" /></div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </PageSection>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-4); }
</style>
