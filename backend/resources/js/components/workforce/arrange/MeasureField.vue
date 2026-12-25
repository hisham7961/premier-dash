<script setup>
/* A measure in metres or degrees. It holds what is typed until it is left or Enter is pressed: a wall does not follow each digit. After that it shows what holds, and says so where that is another. */
import { nextTick, ref, useId, watch } from 'vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { measured } from '../../../lib/workforce/arrange.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    modelValue: { type: Number, default: 0 },
    least: { type: Number, default: 0 },
    most: { type: Number, required: true },
    disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

const { t } = useI18n();
const id = useId();
const shown = (value) => String(Math.round((value ?? 0) * 100) / 100);
const typed = ref(shown(props.modelValue));
const error = ref(null);
watch(() => props.modelValue, (value) => { typed.value = shown(value); error.value = null; });

async function done() {
    const value = measured(typed.value);
    if (value === null || value < props.least || value > props.most) { error.value = t('workforce.arrange.panel.between', { least: shown(props.least), most: shown(props.most) }); return; }
    error.value = null;
    typed.value = shown(value);
    if (value !== Math.round((props.modelValue ?? 0) * 100) / 100) {
        emit('update:modelValue', value);
        await nextTick();
        typed.value = shown(props.modelValue);
        if (Math.abs(props.modelValue - value) > 0.02) error.value = t('workforce.arrange.panel.noRoom', { now: typed.value });
    }
}
</script>

<template>
  <UiField :label="label" :for-id="id" :error="error"><UiInput :id="id" v-model="typed" numeric :disabled="disabled" inputmode="decimal" :invalid="error !== null" @change="done" @keydown.enter.prevent="done" /></UiField>
</template>
