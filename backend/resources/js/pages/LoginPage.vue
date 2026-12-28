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

/** The page the reader was on when the session ended, which the router kept in `next`. */
const returning = computed(() => typeof route.query.next === 'string' && route.query.next !== '');

const email = ref('');
const password = ref('');
const code = ref('');
const recoveryCode = ref('');
const useRecovery = ref(false);
const busy = ref(false);
const formError = ref(null);
const fieldErrors = ref({});
/** Somebody is recovering this account, which whoever holds it can stop. */
const inRecovery = ref(false);

const stage = computed(() => (auth.twoFactorChallenge ? 'two-factor' : 'password'));

function deviceName() {
    // Identifies the token in "signed-in devices" without fingerprinting the browser.
    const platform = navigator.userAgentData?.platform ?? navigator.platform ?? 'browser';
    return `${t('auth.deviceName')} — ${platform}`.slice(0, 120);
}

function handleError(cause) {
    fieldErrors.value = {};
    if (cause instanceof ApiError) {
        inRecovery.value = cause.payload?.error === 'account_in_recovery';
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
    inRecovery.value = false;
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
    inRecovery.value = false;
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
        <!-- The first screen anyone sees, and the only one that says what this is. The panel is the
             same graphite as the tile that leads the dashboard. -->
        <aside class="login__panel ink">
            <div class="login__brand">
                <span class="login__mark" aria-hidden="true">P</span>
                <span class="login__name">{{ t('app.name') }}</span>
            </div>
            <p class="login__lead">{{ t('auth.lead') }}</p>
            <p class="t-body-sm login__panelNote">{{ t('auth.privateNotice') }}</p>
        </aside>

        <div class="login__pane">

        <form v-if="stage === 'password'" class="login__card" @submit.prevent="submitPassword">
            <h1 class="t-h2 login__title">{{ t('auth.signIn') }}</h1>

            <!-- Why you are looking at this screen rather than the page you were on. -->
            <p v-if="auth.endedReason === 'expired'" class="t-body-sm login__note" role="status">
                {{ returning ? t('auth.sessionEndedReturning') : t('auth.sessionEnded') }}
            </p>

            <!--
                `type="text"`, not `type="email"`. An account the owner creates by hand may have
                no address at all — his decision, so that he can make a colleague an account and
                hand it over — and the browser's own validation on an email field refuses a bare
                username before anything is sent, which would have made those accounts
                unusable from this screen while the API accepted them perfectly well.

                The payload key stays `email` on purpose. It is the published contract, both
                clients send it, and the login rate limiter buckets per account from
                `$request->input('email')` — renaming the field would have dropped every attempt
                into one shared bucket, which is a defect that limiter has already been fixed
                for once. The field carries either identifier; only its name is historical.
            -->
            <UiField :label="t('auth.signInName')" for-id="email" :error="fieldErrors.email" required>
                <UiInput id="email" v-model="email" type="text" autocomplete="username" :invalid="Boolean(fieldErrors.email)" />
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
            <!-- A page of its own and not a route: it stands outside the application, for somebody without a session. -->
            <a v-if="inRecovery" class="login__link login__link--start" href="/recover/stop">{{ t('auth.stopRecovery') }}</a>

            <UiButton type="submit" variant="primary" block :loading="busy">
                {{ busy ? t('auth.signingIn') : t('auth.signIn') }}
            </UiButton>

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
            <a v-if="inRecovery" class="login__link login__link--start" href="/recover/stop">{{ t('auth.stopRecovery') }}</a>

            <UiButton type="submit" variant="primary" block :loading="busy">{{ t('auth.verify') }}</UiButton>

            <button type="button" class="login__link" @click="useRecovery = !useRecovery">
                {{ useRecovery ? t('auth.useCode') : t('auth.useRecovery') }}
            </button>

            <details class="t-body-sm login__lost">
                <summary>{{ t('auth.lostBoth') }}</summary>
                <p>{{ t('auth.lostBothBody') }}</p>
            </details>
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
    </div>
</template>

<style scoped>
.login {
    width: 100%;
    max-width: 920px;
    display: grid;
    grid-template-columns: 1fr;
    border-radius: var(--radius-xl);
    overflow: hidden;
    box-shadow: var(--e3);
    background: var(--surface);
}
.login__panel {
    padding: var(--space-6);
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
}
.login__lead {
    margin: 0;
    font-size: var(--type-4);
    line-height: var(--leading-body);
    font-weight: 500;
    max-width: 24ch;
}
.login__panelNote {
    margin: 0;
    color: var(--text-2);
    max-width: 34ch;
}
.login__pane {
    padding: var(--space-6);
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    justify-content: center;
}
.login__brand {
    display: flex;
    align-items: center;
    gap: var(--space-2);
}
.login__mark {
    width: 36px;
    height: 36px;
    border-radius: var(--corner-inner);
    background: var(--bone);
    color: var(--on-bone);
    display: grid;
    place-items: center;
    font-weight: 500;
}
.login__name {
    font-weight: 500;
    font-size: var(--type-3);
}
.login__card {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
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
    color: var(--danger-text);
}
.login__note {
    margin: 0;
    padding: var(--space-3) var(--space-3);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    background: var(--surface-sunken);
    color: var(--text-muted);
}
.login__link {
    border: 0;
    background: transparent;
    color: var(--brand-ink);
    text-decoration-line: underline;
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    cursor: pointer;
    min-height: 32px;
}
.login__link--start {
    align-self: flex-start;
    display: inline-flex;
    align-items: center;
}
.login__lost {
    color: var(--text-muted);
}
.login__lost summary {
    min-height: 32px;
    align-content: center;
    cursor: pointer;
}
.login__lost p {
    margin: var(--space-1) 0 0;
    line-height: var(--leading-body);
}
.login__locales {
    display: flex;
    gap: var(--space-2);
    justify-content: center;
}

/* Side by side once there is room for both; stacked below that, panel first. */
@media (min-width: 820px) {
    .login {
        grid-template-columns: 5fr 6fr;
    }
    .login__panel {
        padding: var(--space-6) var(--space-6);
        justify-content: center;
    }
    .login__pane {
        padding: var(--space-6) var(--space-6);
    }
}
.login__locale {
    border: 0;
    background: transparent;
    color: var(--text-muted);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    cursor: pointer;
    padding: var(--space-2) var(--space-3);
    border-radius: var(--radius-sm);
}
.login__locale--active {
    color: var(--brand-ink);
    background: var(--brand-50);
}
</style>
