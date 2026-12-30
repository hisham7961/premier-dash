<script setup>
/*
 * A search over one list. It asks once the typing stops, and asks nothing for a single letter,
 * which nearly every row contains.
 */
import { onBeforeUnmount, ref, watch } from 'vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';

const props = defineProps({
    modelValue: { type: String, default: '' },
    id: { type: String, required: true },
    label: { type: String, required: true },
    /** In a bar of filters the name over the field is only read out, so it stands in the field. Where the name is in sight: '', or an example. */
    placeholder: { type: String, default: null },
});
const emit = defineEmits(['update:modelValue']);

const typed = ref(props.modelValue);
let timer = null;

function ask() {
    clearTimeout(timer);
    const term = typed.value.trim();

    if (term.length !== 1 && term !== props.modelValue) emit('update:modelValue', term);
}

function type(value) {
    typed.value = value;
    clearTimeout(timer);
    timer = setTimeout(ask, 350);
}

watch(() => props.modelValue, (value) => { if (value !== typed.value.trim()) typed.value = value; });
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
  <UiField :label="label" :for-id="id">
    <UiInput :id="id" type="search" :model-value="typed" :placeholder="placeholder ?? label" autocomplete="off" @update:model-value="type" @keydown.enter.prevent="ask" />
  </UiField>
</template>
