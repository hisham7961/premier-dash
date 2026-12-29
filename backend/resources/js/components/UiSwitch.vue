<script setup>
/* On or off, at once. What has to be saved first is a box to tick. */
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
    gap: var(--space-3);
    cursor: pointer;
    min-height: 40px;
}
.switch--disabled {
    cursor: not-allowed;
}
.switch__input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}
.switch__track {
    width: 46px;
    height: 28px;
    border-radius: var(--corner-pill);
    background: var(--well);
    border: 1.5px solid var(--edge);
    position: relative;
    transition: background-color var(--time-quick) var(--spring), border-color var(--time-quick) var(--spring);
    flex-shrink: 0;
}
.switch__thumb {
    position: absolute;
    inset-block-start: 3.5px;
    inset-inline-start: 3.5px;
    width: 18px;
    height: 18px;
    border-radius: var(--corner-pill);
    background: var(--text-2);
    transition: transform var(--time-quick) var(--spring), background-color var(--time-quick) var(--spring);
}
/* On is full, with a hole of light in its bead: told by the shape, before the colour. */
.switch__input:checked + .switch__track { background: var(--bone); border-color: var(--bone); }
.switch__input:checked + .switch__track .switch__thumb { transform: translateX(18px); background: var(--on-bone); box-shadow: inset 0 0 0 5px var(--on-bone), inset 0 0 0 9px var(--signal); }
html[dir='rtl'] .switch__input:checked + .switch__track .switch__thumb { transform: translateX(-18px); }
.switch__input:focus-visible + .switch__track { outline: 2px solid var(--text); outline-offset: 2px; }
.switch__label {
    color: var(--text);
}
.switch--disabled .switch__label { color: var(--on-shut); }
.switch--disabled .switch__track { border-style: dashed; }
.switch--disabled .switch__thumb { opacity: 0.6; }
</style>
