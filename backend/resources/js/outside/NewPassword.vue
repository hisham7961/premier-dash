<script setup>
/* A password somebody chooses, written twice. What it has to be is said before it is typed and not after it is refused. */
import { computed, ref } from 'vue';
import UiField from '../components/UiField.vue';
import SecretInput from '../components/ui/SecretInput.vue';
import { formatList } from '../lib/format.js';
import { count, locale, say, secretWords } from './language.js';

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
    <SecretInput id="password" v-model="password" v-model:shown="shown" autocomplete="new-password" :words="secretWords" :invalid="Boolean(error)" />
  </UiField>

  <!-- One eye for both: they are to be the same. -->
  <UiField :label="say('invitation.again')" for-id="again" :error="differs ? say('invitation.different') : null" required>
    <SecretInput id="again" v-model="again" v-model:shown="shown" :eye="false" autocomplete="new-password" :words="secretWords" :invalid="differs" @update:model-value="differs = false" />
  </UiField>
</template>
