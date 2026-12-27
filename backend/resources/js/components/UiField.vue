<script setup>
/* Label + control + error, so every form in the app reports problems the same way. */
import { sayFieldLabel } from '../composables/useFieldLabel.js';

const props = defineProps({
    label: { type: String, required: true },
    hint: { type: String, default: null },
    error: { type: String, default: null },
    forId: { type: String, default: null },
    required: { type: Boolean, default: false },
});

const labelId = sayFieldLabel(props.forId !== null);
</script>

<template>
    <div class="field">
        <label :id="labelId" class="t-label field__label" :for="forId">
            {{ label }}
            <span v-if="required" aria-hidden="true" class="field__required">*</span>
        </label>
        <slot />
        <p v-if="error" class="t-body-sm field__error" role="alert">{{ error }}</p>
        <p v-else-if="hint" class="t-body-sm field__hint">{{ hint }}</p>
    </div>
</template>

<style scoped>
.field {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
}
.field__label {
    color: var(--text-muted);
}
.field__required {
    color: var(--danger-text);
}
.field__error {
    margin: 0;
    color: var(--danger-text);
}
.field__hint {
    margin: 0;
    color: var(--text-subtle);
}
</style>
