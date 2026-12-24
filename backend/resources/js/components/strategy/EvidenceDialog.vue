<script setup>
/* What one record rests on, asked for when somebody wants to see it, and again each time: rights are asked when it is read. */
import EvidenceList from './EvidenceList.vue';
import ResourceState from '../ResourceState.vue';
import UiModal from '../UiModal.vue';
import { useI18n } from '../../i18n/index.js';
import { useStrategyResource } from '../../composables/useStrategyView.js';

const props = defineProps({
    /** The address behind the door of the company that answers with the evidence, `/brands/3/evidence`, or null while it is closed. */
    path: { type: String, default: null },
    /** What it is the evidence of. */
    what: { type: String, default: null },
});
defineEmits(['close']);

const { t } = useI18n();
/** An address may bring its own question: `/profile/evidence?section=markets&key=…`. */
const asked = () => { const [at, own] = props.path.split('?'); return [at, Object.fromEntries(new URLSearchParams(own))]; };
const evidence = useStrategyResource((ask) => ask(...asked()), { ready: () => props.path !== null, also: () => props.path });
</script>

<template>
  <UiModal :open="path !== null" :title="what ? t('strategy.parts.evidence.openOf', { what }) : t('strategy.parts.evidence.open')" size="lg" @close="$emit('close')">
    <ResourceState v-if="path !== null" :resource="evidence" :rows="4">
      <EvidenceList :evidence="evidence.data.value.data.evidence ?? evidence.data.value.data" />
    </ResourceState>
  </UiModal>
</template>
