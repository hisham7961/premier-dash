<script setup>
/*
 * A box with its name over it and what is said of it under it: how it is filled in, or why it was not taken. `changed` marks a box
 * whose words are not saved yet. Every form tells its troubles in this one way.
 */
import { computed, ref } from 'vue';
import UiIcon from './UiIcon.vue';
import { isolateFigures } from './figureText.js';
import { sayFieldLabel } from '../composables/useFieldLabel.js';
import { useI18n } from '../i18n/index.js';
import { useAskedFor } from '../composables/useAskedFor.js';

const props = defineProps({
    label: { type: String, required: true },
    hint: { type: String, default: null },
    error: { type: String, default: null },
    forId: { type: String, default: null },
    required: { type: Boolean, default: false },
    changed: { type: Boolean, default: false },
});

const labelId = sayFieldLabel(props.forId !== null);
const { t } = useI18n();
const box = ref(null);
/** Asked for by the dialog around it, until something is written. */
const { isAsked } = useAskedFor(box, () => props.required);
const wrong = computed(() => props.error ?? (isAsked.value ? t('legal.compliance.form.needed') : null));
</script>

<template>
    <div ref="box" class="field" :class="{ 'field--wrong': wrong, 'field--changed': changed }" @input="isAsked = false" @change="isAsked = false">
        <label :id="labelId" class="t-label field__label" :for="forId">
            {{ label }}
            <span v-if="required" aria-hidden="true" class="field__required">*</span>
        </label>
        <slot />
        <p v-if="wrong" class="t-body-sm field__error" role="alert"><UiIcon name="alert" :size="15" class="field__sign" /><span>{{ wrong }}</span></p>
        <!-- How it is filled in stays in sight while it is only empty. -->
        <p v-if="hint && !error" class="t-body-sm field__hint">{{ isolateFigures(hint) }}</p>
    </div>
</template>

<style scoped>
.field {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
    min-width: 0;
}
.field__label { display: flex; align-items: center; gap: var(--space-1); padding-inline: var(--space-1); color: var(--text-2); transition: color var(--time-quick) var(--spring); }
.field:focus-within > .field__label { color: var(--text); }
.field__required { color: var(--danger-text); }
/* Written, and not saved yet: a drop before the name. */
.field--changed > .field__label::before { content: ''; flex: none; inline-size: 7px; block-size: 7px; border-radius: var(--corner-pill); background: var(--watch); }
.field__error,
.field__hint { margin: 0; padding-inline: var(--space-1); color: var(--text-3); }
.field__error { display: flex; align-items: flex-start; gap: var(--space-2); color: var(--danger-text); }
.field__sign { flex: none; block-size: 1lh; }
</style>
