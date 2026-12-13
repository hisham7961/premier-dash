<script setup>
/*
 * Sign-in, including the second factor.
 *
 * There is no "create an account" link and there never will be: accounts are created by the
 * owner in Administration. The screen says so, so an invited colleague is not left looking
 * for a registration form that does not exist.
 */
import { ref, computed } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import { useAuthStore } from '../stores/auth.js';
import { useI18n, LOCALES } from '../i18n/index.js';
import { ApiError } from '../api/client.js';

const auth = useAuthStore();
const router = useRouter();
const route = useRoute();
const { t, locale, setLocale } = useI18n();

const email = ref('');
const password = ref('');
const code = ref('');
const recoveryCode = ref('');
const useRecovery = ref(false);
const busy = ref(false);
const formError = ref(null);
const fieldErrors = ref({});

const stage = computed(() => (auth.twoFactorChallenge ? 'two-factor' : 'password'));

function deviceName() {
    // Identifies the token in "signed-in devices" without fingerprinting the browser.
    const platform = navigator.userAgentData?.platform ?? navigator.platform ?? 'browser';
    return `${t('auth.deviceName')} — ${platform}`.slice(0, 120);
}

function handleError(cause) {
    fieldErrors.value = {};
    if (cause instanceof ApiError) {
        if (cause.isValidation) {
            fieldErrors.value = Object.fromEntries(
                Object.entries(cause.errors ?? {}).map(([key, messages]) => [key, messages[0]]),
            );
            formError.value = Object.keys(cause.errors ?? {}).length ? null : cause.message;
            return;
        }
        formError.value = cause.message;
        return;
    }
    formError.value = t('states.errorBody');
}

async function submitPassword() {
    busy.value = true;
    formError.value = null;
    try {
        const result = await auth.signIn({ email: email.value, password: password.value, deviceName: deviceName() });
        if (!result.twoFactorRequired) {
            router.push(route.query.next ?? '/');
        }
    } catch (cause) {
        handleError(cause);
    } finally {
        busy.value = false;
    }
}

async function submitTwoFactor() {
    busy.value = true;
    formError.value = null;
    try {
        await auth.submitTwoFactor(
            useRecovery.value ? { recoveryCode: recoveryCode.value } : { code: code.value },
        );
        router.push(route.query.next ?? '/');
    } catch (cause) {
        handleError(cause);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="login">
        <div class="login__brand">
            <span class="login__mark" aria-hidden="true">P</span>
            <span class="login__name">{{ t('app.name') }}</span>
        </div>

        <form v-if="stage === 'password'" class="login__card" @submit.prevent="submitPassword">
            <h1 class="t-h2 login__title">{{ t('auth.signIn') }}</h1>

            <UiField :label="t('auth.email')" for-id="email" :error="fieldErrors.email" required>
                <UiInput id="email" v-model="email" type="email" autocomplete="username" :invalid="Boolean(fieldErrors.email)" />
            </UiField>

            <UiField :label="t('auth.password')" for-id="password" :error="fieldErrors.password" required>
                <UiInput
                    id="password"
                    v-model="password"
                    type="password"
                    autocomplete="current-password"
                    :invalid="Boolean(fieldErrors.password)"
                />
            </UiField>

            <p v-if="formError" class="t-body-sm login__error" role="alert">{{ formError }}</p>

            <UiButton type="submit" variant="primary" block :loading="busy">
                {{ busy ? t('auth.signingIn') : t('auth.signIn') }}
            </UiButton>

            <p class="t-body-sm login__notice">{{ t('auth.privateNotice') }}</p>
        </form>

        <form v-else class="login__card" @submit.prevent="submitTwoFactor">
            <h1 class="t-h2 login__title">{{ t('auth.twoFactorTitle') }}</h1>
            <p class="t-body-sm login__hint">{{ t('auth.twoFactorHint') }}</p>

            <UiField
                v-if="!useRecovery"
                :label="t('auth.code')"
                for-id="code"
                :error="fieldErrors.code"
                required
            >
                <UiInput
                    id="code"
                    v-model="code"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    numeric
                    :invalid="Boolean(fieldErrors.code)"
                />
            </UiField>

            <UiField v-else :label="t('auth.recoveryCode')" for-id="recovery" :error="fieldErrors.recovery_code" required>
                <UiInput id="recovery" v-model="recoveryCode" :invalid="Boolean(fieldErrors.recovery_code)" />
            </UiField>

            <p v-if="formError" class="t-body-sm login__error" role="alert">{{ formError }}</p>

            <UiButton type="submit" variant="primary" block :loading="busy">{{ t('auth.verify') }}</UiButton>

            <button type="button" class="login__link" @click="useRecovery = !useRecovery">
                {{ useRecovery ? t('auth.useCode') : t('auth.useRecovery') }}
            </button>
        </form>

        <div class="login__locales">
            <button
                v-for="entry in LOCALES"
                :key="entry.key"
                type="button"
                class="login__locale"
                :class="{ 'login__locale--active': locale === entry.key }"
                @click="setLocale(entry.key)"
            >
                {{ entry.label }}
            </button>
        </div>
    </div>
</template>

<style scoped>
.login {
    width: 100%;
    max-width: 400px;
    display: flex;
    flex-direction: column;
    gap: 20px;
    align-items: center;
}
.login__brand {
    display: flex;
    align-items: center;
    gap: 10px;
}
.login__mark {
    width: 36px;
    height: 36px;
    border-radius: 11px;
    background: var(--hero);
    color: #fff;
    display: grid;
    place-items: center;
    font-weight: 700;
}
.login__name {
    font-weight: 700;
    font-size: 17px;
}
.login__card {
    width: 100%;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-xl);
    box-shadow: var(--e2);
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}
.login__title {
    margin: 0;
}
.login__hint,
.login__notice {
    margin: 0;
    color: var(--text-muted);
}
.login__notice {
    text-align: center;
    color: var(--text-subtle);
}
.login__error {
    margin: 0;
    color: var(--danger);
}
.login__link {
    border: 0;
    background: transparent;
    color: var(--brand-600);
    font: inherit;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    min-height: 32px;
}
.login__locales {
    display: flex;
    gap: 6px;
}
.login__locale {
    border: 0;
    background: transparent;
    color: var(--text-muted);
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    padding: 6px 10px;
    border-radius: var(--radius-sm);
}
.login__locale--active {
    color: var(--brand-600);
    background: var(--brand-50);
}
</style>
