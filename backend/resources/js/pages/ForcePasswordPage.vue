<script setup>
/*
 * Shown when an administrator-set password is still in place. The API blocks every other
 * endpoint until this is done, so the UI blocks every other page too.
 */
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import { auth as authApi } from '../api/endpoints.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { ApiError } from '../api/client.js';

const auth = useAuthStore();
const ui = useUiStore();
const router = useRouter();
const { t } = useI18n();

const current = ref('');
const next = ref('');
const confirmation = ref('');
const busy = ref(false);
const errors = ref({});

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        await authApi.changePassword({
            current_password: current.value,
            password: next.value,
            password_confirmation: confirmation.value,
        });
        await auth.refresh();
        ui.toast(t('app.saved'), 'success');
        router.push('/');
    } catch (cause) {
        if (cause instanceof ApiError && cause.isValidation) {
            errors.value = Object.fromEntries(
                Object.entries(cause.errors ?? {}).map(([key, messages]) => [key, messages[0]]),
            );
        } else {
            errors.value = { password: cause.message };
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <form class="pw" @submit.prevent="submit">
        <h1 class="t-h2 pw__title">{{ t('auth.mustChangeTitle') }}</h1>
        <p class="t-body-sm pw__hint">{{ t('auth.mustChangeHint') }}</p>

        <UiField :label="t('auth.currentPassword')" for-id="pw-current" :error="errors.current_password" required>
            <UiInput id="pw-current" v-model="current" type="password" autocomplete="current-password" />
        </UiField>

        <UiField :label="t('auth.newPassword')" for-id="pw-new" :error="errors.password" required>
            <UiInput id="pw-new" v-model="next" type="password" autocomplete="new-password" />
        </UiField>

        <UiField :label="t('auth.confirmPassword')" for-id="pw-confirm" required>
            <UiInput id="pw-confirm" v-model="confirmation" type="password" autocomplete="new-password" />
        </UiField>

        <UiButton type="submit" variant="primary" block :loading="busy">{{ t('auth.changePassword') }}</UiButton>
    </form>
</template>

<style scoped>
.pw {
    width: 100%;
    max-width: 420px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-xl);
    box-shadow: var(--e2);
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}
.pw__title { margin: 0; }
.pw__hint { margin: 0; color: var(--text-muted); }
</style>
