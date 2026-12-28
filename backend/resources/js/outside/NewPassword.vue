<script setup>
/* A password somebody chooses, written twice. What it has to be is said before it is typed and not after it is refused. */
import { computed, ref } from 'vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import { formatList } from '../lib/format.js';
import { count, locale, say } from './language.js';

const props = defineProps({
    /** The server's rules for it. */
    policy: { type: Object, default: () => ({}) },
    signsInAs: { type: String, default: null },
    /** Why it was not taken. */
    error: { type: String, default: null },
});
const password = defineModel({ type: String, required: true });
const again = defineModel('again', { type: String, required: true });

const shown = ref(false);
const differs = ref(false);

const asked = computed(() => {
    const length = count('invitation.atLeast', props.policy.min_length ?? 1);
    const parts = ['require_letters', 'require_mixed_case', 'require_numbers', 'require_symbols']
        .filter((part) => props.policy[part])
        .map((part) => say(`invitation.${part}`));

    return parts.length ? say('invitation.with', { length, parts: formatList(parts, locale.value) }) : length;
});

/** Whether the two are the same. Asked before anything is sent, and the page says it under the second. */
function agrees() {
    differs.value = password.value !== again.value;

    return !differs.value;
}

defineExpose({ agrees });
</script>

<template>
    <!-- For a password manager, which keeps a password under the name that stands beside it. -->
    <input class="sr-only" type="text" name="username" autocomplete="username" :value="signsInAs" readonly tabindex="-1" aria-hidden="true" />

    <UiField :label="say('invitation.password')" for-id="password" :hint="asked" :error="error" required>
        <UiInput id="password" v-model="password" :type="shown ? 'text' : 'password'" autocomplete="new-password" :invalid="Boolean(error)" />
    </UiField>

    <UiField :label="say('invitation.again')" for-id="again" :error="differs ? say('invitation.different') : null" required>
        <UiInput
            id="again"
            v-model="again"
            :type="shown ? 'text' : 'password'"
            autocomplete="new-password"
            :invalid="differs"
            @update:model-value="differs = false"
        />
    </UiField>

    <label class="show t-body-sm">
        <input v-model="shown" type="checkbox" />
        {{ say('invitation.show') }}
    </label>
</template>

<style scoped>
.show {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    min-height: 32px;
    color: var(--text-muted);
}
.show input {
    width: 18px;
    height: 18px;
    margin: 0;
    accent-color: var(--brand-fill);
}
</style>
