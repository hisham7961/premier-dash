<script setup>
/*
 * Somebody's own second factor: whether it is on, adding an authenticator, new recovery codes, and
 * switching it off.
 *
 * The password is asked for before anything changes, and beside it a code as soon as there is a second
 * factor to ask. The authenticator counts once a code from it was right, so somebody who leaves half way
 * has changed nothing.
 */
import { computed, nextTick, ref } from 'vue';
import AuthenticatorSetup from './AuthenticatorSetup.vue';
import RecoveryCodes from './RecoveryCodes.vue';
import ActForm from '../legal/ActForm.vue';
import PlainForm from '../legal/PlainForm.vue';
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import UiCard from '../UiCard.vue';
import { auth as authApi } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn } = useI18n();
const auth = useAuthStore();

/** Which act is being asked about: `on`, `codes` or `off`. */
const asking = ref(null);
/** The authenticator being added, from the server's answer. */
const enrolment = ref(null);
/** Recovery codes somebody has not put away yet. They are in this page and nowhere else. */
const codes = ref(null);
const byRecoveryCode = ref(false);

const word = (name) => t(`settings.secondFactor.${name}`);
const left = computed(() => auth.user?.security?.recovery_codes_left ?? null);

const password = computed(() => ({ key: 'current_password', type: 'password', label: t('auth.currentPassword'), required: true, wide: true }));
const code = computed(() => (byRecoveryCode.value
    ? { key: 'recovery_code', type: 'text', label: t('auth.recoveryCode'), hint: t('reauth.recoveryHint'), required: true, wide: true }
    : { key: 'code', type: 'code', label: t('auth.code'), hint: t('reauth.codeHint'), required: true, wide: true }));
const shown = computed(() => ({ key: 'code', type: 'code', label: word('code'), hint: word('codeHint'), required: true, wide: true }));

const acts = computed(() => ({
    on: { title: t('settings.enableTwoFactor'), body: word('onLead'), action: word('next'), fields: [password.value], send: authApi.twoFactorBegin },
    codes: { title: t('settings.regenerate'), body: word('codesLead'), action: word('makeCodes'), fields: [password.value, code.value], send: authApi.recoveryCodes },
    off: { title: word('offTitle'), body: word('offLead'), action: word('off'), danger: true, said: word('isOff'), fields: [password.value, code.value], send: authApi.twoFactorDisable },
}));

function ask(act) {
    byRecoveryCode.value = false;
    asking.value = act;
}

async function done(answer) {
    if (asking.value === 'on') enrolment.value = answer;
    else {
        enrolment.value = null;
        codes.value = answer.recovery_codes ?? null;
        await auth.refresh();
    }

    await nextTick();
    document.getElementById(enrolment.value ? 'scan' : 'codes')?.focus();
}
</script>

<template>
    <UiCard :title="t('settings.twoFactor')">
        <template #actions>
            <StatusChip
                :tone="auth.twoFactorEnabled ? 'positive' : 'warning'"
                :label="t(auth.twoFactorEnabled ? 'settings.twoFactorOn' : 'settings.twoFactorOff')"
            />
        </template>

        <RecoveryCodes v-if="codes" :codes="codes" :say="word">
            <UiButton size="sm" variant="ghost" @click="codes = null">{{ word('kept') }}</UiButton>
        </RecoveryCodes>

        <div v-else-if="enrolment" class="second">
            <p class="t-body-sm second__lead">{{ word('add') }}</p>
            <AuthenticatorSetup :enrolment="enrolment" :say="word" />
            <PlainForm :action="word('finish')" :fields="[shown]" :send="authApi.twoFactorConfirm" @done="done">
                <template #aside><UiButton variant="ghost" @click="enrolment = null">{{ t('app.cancel') }}</UiButton></template>
            </PlainForm>
        </div>

        <div v-else class="second">
            <p class="t-body-sm second__lead">{{ word(auth.twoFactorEnabled ? 'whenOn' : 'whenOff') }}</p>
            <p v-if="auth.twoFactorEnabled && left !== null" class="t-body-sm" :class="{ second__none: left === 0 }">
                {{ left === 0 ? word('noneLeft') : tn('settings.secondFactor.left', left) }}
            </p>
            <div class="second__acts">
                <UiButton v-if="!auth.twoFactorEnabled" variant="primary" @click="ask('on')">{{ t('settings.enableTwoFactor') }}</UiButton>
                <template v-else>
                    <UiButton @click="ask('codes')">{{ t('settings.regenerate') }}</UiButton>
                    <UiButton variant="danger" @click="ask('off')">{{ word('off') }}</UiButton>
                </template>
            </div>
        </div>

        <ActForm v-if="asking" open size="sm" v-bind="acts[asking]" @done="done" @close="asking = null">
            <template v-if="asking !== 'on'" #after>
                <button type="button" class="second__switch" @click="byRecoveryCode = !byRecoveryCode">
                    {{ t(byRecoveryCode ? 'reauth.useCode' : 'reauth.useRecovery') }}
                </button>
            </template>
        </ActForm>
    </UiCard>
</template>

<style scoped>
.second { display: flex; flex-direction: column; gap: var(--space-3); }
.second p { margin: 0; }
.second .second__lead { color: var(--text-muted); max-width: 46rem; }
.second .second__none { font-weight: 500; color: var(--danger-text); }
.second__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.second__switch {
    justify-self: start;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--brand-ink);
    font: inherit;
    font-size: var(--type-1);
    text-decoration: underline;
    cursor: pointer;
}
</style>
