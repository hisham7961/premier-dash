<script setup>
/* A day somebody chooses, for an act that needs one. */
import { ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    action: { type: String, required: true },
    label: { type: String, required: true },
    body: { type: String, default: null },
    /** The day to start from, where the paper gives one. */
    day: { type: String, default: null },
    busy: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'chosen']);

const chosen = ref('');
watch(() => props.open, (open) => { if (open) chosen.value = props.day ?? ''; }, { immediate: true });
</script>

<template>
  <ActDialog :open="open" :title="title" :action="action" :body="body" size="sm" :busy="busy" :refusals="refusals" :missing="!chosen" @close="emit('close')" @done="emit('chosen', chosen)">
    <slot />
    <UiField :label="label" for-id="chosen-day" required>
      <UiInput id="chosen-day" v-model="chosen" type="date" />
    </UiField>
  </ActDialog>
</template>
