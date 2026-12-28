<script setup>
/*
 * A register without a row. Where it has been narrowed that is an answer about the narrowing, with a press that lets everything in again;
 * where it has not, there is nothing yet, and it says what would fill it.
 *
 *     <NothingFound :narrowed="isNarrowed" :nothing="t('orders.empty')" @all="letAll" />
 *
 * `isNarrowed` and `letAll` come from `useListQuery`.
 */
import StateBlock from '../StateBlock.vue';
import UiButton from '../UiButton.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    narrowed: { type: Boolean, default: false },
    /** What would fill it, where nothing narrows it. */
    nothing: { type: String, required: true },
});
defineEmits(['all']);
const { t } = useI18n();
</script>

<template>
  <StateBlock state="empty" :title="narrowed ? t('records.noneMatch') : null" :body="narrowed ? t('records.noneMatchBody') : nothing" :retryable="false">
    <UiButton v-if="narrowed" class="all" variant="secondary" size="sm" @click="$emit('all')">{{ t('records.letAll') }}</UiButton>
  </StateBlock>
</template>

<style scoped>
.all { margin-block-start: var(--space-3); }
</style>
