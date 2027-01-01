<script setup>
/* What the messages are narrowed by: the box, the kind, and what a page that leads here asked for. It stands over the list and over what stands there while the list does not answer. */
import FilterBar from '../../legal/FilterBar.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    box: { type: String, required: true },
    boxes: { type: Array, required: true },
    kind: { type: String, default: '' },
    kinds: { type: Array, required: true },
    /** `order`, `project`, `meeting` or `employee`, where the address names one. */
    only: { type: String, default: null },
});
/** `set(changes)` of the list. */
defineEmits(['set']);

const { t } = useI18n();
const word = (key) => t(`workforce.talk.messages.${key}`);
</script>

<template>
  <div class="bar">
    <SegmentedTabs :model-value="box" :options="boxes" :aria-label="word('boxes')" @update:model-value="$emit('set', { box: $event === 'inbox' ? '' : $event })" />
    <FilterBar>
      <UiField :label="word('kind')" for-id="messages-kind"><UiSelect id="messages-kind" :model-value="kind" :options="kinds" @update:model-value="$emit('set', { kind: $event })" /></UiField>
    </FilterBar>
    <p v-if="only" class="narrowed"><span>{{ word(`only.${only}`) }}</span><UiButton size="sm" variant="ghost" @click="$emit('set', { [only]: '' })">{{ word('showAll') }}</UiButton></p>
  </div>
</template>

<style scoped>
.bar { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); }
.narrowed { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
