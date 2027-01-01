<script setup>
/* One record opened by its number in the address, or that it is not there: another company's reads the same. */
import { computed } from 'vue';
import ResourceState from '../../ResourceState.vue';
import StateBlock from '../../StateBlock.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    resource: { type: Object, required: true },
    /** What the way back says, where the record has none of its own above it. */
    back: { type: String, default: null },
});
defineEmits(['back']);
const { t } = useI18n();
const isMissing = computed(() => props.resource.error.value?.status === 404);
</script>

<template>
  <div class="opened">
    <UiButton v-if="back" size="sm" variant="ghost" class="opened__back" @click="$emit('back')">{{ back }}</UiButton>
    <StateBlock v-if="isMissing" state="empty" :title="t('strategy.know.missing.title')" :body="t('strategy.know.missing.body')" :retryable="false" />
    <ResourceState v-else :resource="resource" :rows="6">
      <template v-if="$slots.coming" #coming="it"><slot name="coming" v-bind="it" /></template>
      <div class="opened__parts"><slot :one="resource.data.value.data" /></div>
    </ResourceState>
  </div>
</template>

<style scoped>
.opened, .opened__parts { display: flex; flex-direction: column; gap: var(--space-5); min-width: 0; }
.opened { gap: var(--space-3); }
.opened__back { align-self: flex-start; margin-inline-start: calc(-1 * var(--space-3)); color: var(--text); }
</style>
