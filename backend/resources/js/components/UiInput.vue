<script setup>
defineProps({
    modelValue: { type: [String, Number], default: '' },
    type: { type: String, default: 'text' },
    placeholder: { type: String, default: null },
    id: { type: String, default: null },
    autocomplete: { type: String, default: null },
    disabled: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
    inputmode: { type: String, default: null },
    numeric: { type: Boolean, default: false },
});
defineEmits(['update:modelValue']);
</script>

<template>
    <input
        :id="id"
        class="input"
        :class="{ 'input--invalid': invalid, num: numeric }"
        :type="type"
        :value="modelValue"
        :placeholder="placeholder"
        :autocomplete="autocomplete"
        :disabled="disabled"
        :inputmode="inputmode"
        :aria-invalid="invalid ? 'true' : 'false'"
        @input="$emit('update:modelValue', $event.target.value)"
    />
</template>

<style scoped>
.input {
    width: 100%;
    min-height: 38px;
    padding: 0 12px;
    border-radius: var(--radius-md);
    border: 1px solid var(--border-strong);
    background: var(--surface);
    color: var(--text);
    font: inherit;
}
.input::placeholder {
    color: var(--text-subtle);
}
.input:disabled {
    background: var(--surface-sunken);
    color: var(--text-muted);
}
.input--invalid {
    border-color: var(--danger-text);
}
</style>
