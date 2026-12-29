<script setup>
/*
 * An open record of the register: what it is and what is known of it on the wide side; what it rests on and what became of it beside it.
 *
 *     <RecordSides :evidence="one.evidence" :history="one.history"><RecordHead …/>…<template #beside>…</template></RecordSides>
 */
import ChangeHistory from './ChangeHistory.vue';
import EvidenceList from '../EvidenceList.vue';
import PageSection from '../../PageSection.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ evidence: { type: Object, default: null }, history: { type: Array, default: null } });
const { t } = useI18n();
</script>

<template>
  <div class="sides">
    <div><slot /></div>
    <div>
      <slot name="beside" />
      <PageSection v-if="evidence" :title="t('strategy.parts.evidence.open')"><EvidenceList :evidence="evidence" /></PageSection>
      <PageSection v-if="history" :title="t('strategy.know.history.title')"><ChangeHistory :changes="history" /></PageSection>
    </div>
  </div>
</template>

<style scoped>
.sides { display: grid; gap: var(--space-4); min-width: 0; }
.sides > div { display: flex; flex-direction: column; gap: var(--space-4); min-width: 0; }
/* On a narrow screen what waits for a word follows what the record is, before all that is known of it. */
@media (max-width: 1079px) {
    .sides { display: flex; flex-direction: column; }
    .sides > div { display: contents; }
    .sides :deep(.what) { order: -2; }
    .sides :deep(.on-signal) { order: -1; }
}
@media (min-width: 1080px) { .sides { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
</style>
