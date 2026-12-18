<script setup>
defineProps({
    modelValue: { type: [String, Number], required: true },
    options: { type: Array, required: true }, // [{ value, label }]
    onDark: { type: Boolean, default: false },
    ariaLabel: { type: String, default: null },
});
defineEmits(['update:modelValue']);
</script>

<template>
    <div class="seg" :class="{ 'seg--dark': onDark }" role="tablist" :aria-label="ariaLabel ?? undefined">
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            role="tab"
            class="seg__item"
            :class="{ 'seg__item--active': option.value === modelValue }"
            :aria-selected="option.value === modelValue ? 'true' : 'false'"
            @click="$emit('update:modelValue', option.value)"
        >
            {{ option.label }}
        </button>
    </div>
</template>

<style scoped>
.seg {
    display: inline-flex;
    padding: 3px;
    gap: 2px;
    background: var(--surface-sunken);
    border-radius: 999px;
    max-width: 100%;
    overflow-x: auto;
    scrollbar-width: none;
}
.seg::-webkit-scrollbar { display: none; }
.seg--dark {
    background: rgba(255, 255, 255, 0.12);
}
.seg__item {
    border: 0;
    background: transparent;
    color: var(--text-muted);
    font: inherit;
    font-size: 13.5px;
    font-weight: 600;
    padding: 6px 14px;
    border-radius: 999px;
    cursor: pointer;
    white-space: nowrap;
    min-height: 32px;
    transition: background-color var(--motion-base) var(--enter), color var(--motion-base) var(--enter);
}
.seg--dark .seg__item {
    color: rgba(255, 255, 255, 0.72);
}
.seg__item--active {
    background: var(--surface);
    color: var(--text);
    box-shadow: var(--e1);
}
.seg--dark .seg__item--active {
    background: #fff;
    color: #111827;
}
</style>
