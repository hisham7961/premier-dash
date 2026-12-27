<script setup>
/* Whose books are being read, where there is more than one company, and what can be done with them. */
import { computed, useId } from 'vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    companies: { type: Array, required: true },
    companyId: { type: Number, default: null },
    /** Companies of the entity that this reader may not open. */
    notOpen: { type: Number, default: 0 },
});
defineEmits(['choose']);

const { t, tn } = useI18n();
const id = useId();
const options = computed(() => props.companies.map((company) => ({ value: company.id, label: company.name })));
const left = computed(() => (props.notOpen > 0 ? tn('legal.audit.notOpen', props.notOpen) : null));
</script>

<template>
  <div class="bar">
    <UiField v-if="companies.length > 1" class="bar__company" :label="t('legal.audit.company')" :hint="left" :for-id="id">
      <UiSelect :id="id" :model-value="companyId" :options="options" @update:model-value="$emit('choose', Number($event))" />
    </UiField>
    <p v-else class="bar__only">
      <bdi>{{ companies[0]?.name }}</bdi>
      <span v-if="left">{{ left }}</span>
    </p>
    <div class="bar__acts"><slot /></div>
  </div>
</template>

<style scoped>
.bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-3) var(--space-4);
}
.bar__company { flex: 0 1 340px; }
.bar__only {
    display: grid;
    margin: 0;
    font-size: var(--type-2);
    font-weight: 500;
    color: var(--text);
}
.bar__only span { font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.bar__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
