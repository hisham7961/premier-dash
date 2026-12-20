<script setup>
defineProps({
    modelValue: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    label: { type: String, required: true },
});
defineEmits(['update:modelValue']);
</script>

<template>
    <label class="switch" :class="{ 'switch--disabled': disabled }">
        <input
            type="checkbox"
            class="switch__input"
            :checked="modelValue"
            :disabled="disabled"
            @change="$emit('update:modelValue', $event.target.checked)"
        />
        <span class="switch__track" aria-hidden="true"><span class="switch__thumb" /></span>
        <span class="t-body-sm switch__label">{{ label }}</span>
    </label>
</template>

<style scoped>
.switch {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    min-height: 32px;
}
.switch--disabled {
    cursor: not-allowed;
    opacity: 0.6;
}
.switch__input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}
.switch__track {
    width: 38px;
    height: 22px;
    border-radius: 999px;
    background: var(--border-strong);
    position: relative;
    transition: background-color var(--motion-base) var(--enter);
    flex-shrink: 0;
}
.switch__thumb {
    position: absolute;
    inset-block-start: 3px;
    inset-inline-start: 3px;
    width: 16px;
    height: 16px;
    border-radius: 999px;
    background: var(--text-on-brand);
    transition: transform var(--motion-base) var(--enter);
}
.switch__input:checked + .switch__track {
    background: var(--brand-600);
}
.switch__input:checked + .switch__track .switch__thumb {
    transform: translateX(16px);
}
html[dir='rtl'] .switch__input:checked + .switch__track .switch__thumb {
    transform: translateX(-16px);
}
.switch__input:focus-visible + .switch__track {
    outline: 2px solid var(--brand-500);
    outline-offset: 2px;
}
.switch__label {
    color: var(--text);
}
</style>
