<script setup>
/*
 * The password prompt that stands in front of an administrative change.
 *
 * Mounted once in the shell. The API client raises it whenever the server answers
 * `reauth_required`, and resolves the pending request only if the window reopens; a cancel
 * lets the original request fail as it was going to. Nothing here signs anybody out — the
 * token was never in doubt, only how recently its holder proved who they are (SEC-03).
 *
 * Letting somebody else into an account asks for more: the password and a code from the
 * authenticator, for each time, and a recovery code is no answer to it.
 */
import { computed, nextTick, ref, watch } from 'vue';
import UiModal from './UiModal.vue';
import UiButton from './UiButton.vue';
import UiField from './UiField.vue';
import UiInput from './UiInput.vue';
import AlertBanner from './AlertBanner.vue';
import { auth as authApi } from '../api/endpoints.js';
import { setReauthHandler } from '../api/client.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';

const { t, tn } = useI18n();
const auth = useAuthStore();

const open = ref(false);
const password = ref('');
const code = ref('');
const useRecovery = ref(false);
/** The password and a code from the authenticator, good for one act. */
const strong = ref(false);
const busy = ref(false);
const failure = ref('');
const fieldErrors = ref({});
const windowMinutes = ref(null);
const passwordInput = ref(null);

let resolvePending = null;

const needsCode = computed(() => strong.value || auth.twoFactorEnabled);

function reset() {
    password.value = '';
    code.value = '';
    useRecovery.value = false;
    strong.value = false;
    busy.value = false;
    failure.value = '';
    fieldErrors.value = {};
}

function settle(result) {
    const resolve = resolvePending;
    resolvePending = null;
    open.value = false;
    reset();
    resolve?.(result);
}

setReauthHandler((error) => {
    // A second refusal while the prompt is already up means two requests tripped the window at
    // once. The second waits on the same answer rather than stacking another dialog.
    windowMinutes.value = error?.payload?.window_minutes ?? null;

    if (resolvePending) {
        // The stricter of the two answers both.
        if (error?.payload?.strong === true) {
            strong.value = true;
            useRecovery.value = false;
        }

        return new Promise((resolve) => {
            const previous = resolvePending;
            resolvePending = (result) => {
                previous(result);
                resolve(result);
            };
        });
    }

    reset();
    strong.value = error?.payload?.strong === true;
    open.value = true;
    // UiInput's root element is the input itself, so $el is what takes focus.
    nextTick(() => passwordInput.value?.$el?.focus?.());

    return new Promise((resolve) => {
        resolvePending = resolve;
    });
});

/** What was said of a box goes as soon as something is typed in it. */
watch(password, () => { delete fieldErrors.value.password; });
watch(code, () => { delete fieldErrors.value.code; delete fieldErrors.value.recovery_code; });
watch(useRecovery, () => {
    code.value = '';
    fieldErrors.value = {};
});

async function confirm() {
    if (busy.value) return;

    // Pressed before it is whole: what is missing is said at its box, and nothing is asked of the server.
    const codeKey = useRecovery.value ? 'recovery_code' : 'code';
    const missing = [...(password.value ? [] : ['password']), ...(needsCode.value && !code.value ? [codeKey] : [])];
    if (missing.length > 0) {
        fieldErrors.value = Object.fromEntries(missing.map((key) => [key, [t('legal.compliance.form.needed')]]));
        document.getElementById(missing[0] === 'password' ? 'reauth-password' : 'reauth-code')?.focus();

        return;
    }

    busy.value = true;
    failure.value = '';
    fieldErrors.value = {};

    const payload = { password: password.value };
    if (needsCode.value) {
        payload[useRecovery.value ? 'recovery_code' : 'code'] = code.value;
    }
    if (strong.value) payload.strong = true;

    try {
        await authApi.reauthenticate(payload);
        settle(true);
    } catch (error) {
        busy.value = false;
        if (error.isValidation) {
            fieldErrors.value = error.errors ?? {};
        } else {
            failure.value = error.message || t('reauth.failed');
        }
    }
}

function cancel() {
    settle(false);
}

const lasts = computed(() => {
    if (strong.value) return t('reauth.oneAct');

    return windowMinutes.value ? tn('reauth.window', windowMinutes.value) : '';
});
</script>

<template>
    <UiModal lightly :open="open" :title="t('reauth.title')" size="sm" above @close="cancel">
        <form class="reauth" @submit.prevent="confirm">
            <p class="t-body reauth__why">{{ t(strong ? 'reauth.whyEachTime' : 'reauth.why') }}</p>

            <AlertBanner v-if="failure" tone="danger" :title="t('reauth.failed')" :body="failure" />

            <UiField
                :label="t('reauth.password')"
                for-id="reauth-password"
                :error="fieldErrors.password?.[0]"
                required
            >
                <UiInput
                    id="reauth-password"
                    ref="passwordInput"
                    v-model="password"
                    type="password"
                    autocomplete="current-password"
                    :disabled="busy"
                    :invalid="Boolean(fieldErrors.password)"
                />
            </UiField>

            <UiField
                v-if="needsCode"
                :label="useRecovery ? t('reauth.recoveryCode') : t('reauth.code')"
                for-id="reauth-code"
                :error="(useRecovery ? fieldErrors.recovery_code : fieldErrors.code)?.[0]"
                :hint="useRecovery ? t('reauth.recoveryHint') : t('reauth.codeHint')"
                required
            >
                <UiInput
                    id="reauth-code"
                    v-model="code"
                    :inputmode="useRecovery ? 'text' : 'numeric'"
                    autocomplete="one-time-code"
                    :disabled="busy"
                    :invalid="Boolean(useRecovery ? fieldErrors.recovery_code : fieldErrors.code)"
                />
            </UiField>

            <button v-if="needsCode && !strong" type="button" class="reauth__switch" @click="useRecovery = !useRecovery">
                {{ useRecovery ? t('reauth.useCode') : t('reauth.useRecovery') }}
            </button>

            <p v-if="lasts" class="t-caption reauth__note">{{ lasts }}</p>
        </form>

        <template #footer>
            <UiButton variant="ghost" :disabled="busy" @click="cancel">{{ t('app.cancel') }}</UiButton>
            <UiButton variant="signal" :loading="busy" @click="confirm">
                {{ busy ? t('reauth.confirming') : t('reauth.confirm') }}
            </UiButton>
        </template>
    </UiModal>
</template>

<style scoped>
.reauth {
    display: grid;
    gap: var(--space-4);
}
.reauth__why {
    margin: 0;
    color: var(--text-muted);
}
.reauth__switch {
    justify-self: start;
    border: 0;
    background: transparent;
    padding: 0;
    color: var(--brand-ink);
    font: inherit;
    cursor: pointer;
    text-decoration: underline;
}
.reauth__note {
    margin: 0;
    color: var(--text-muted);
}
</style>
