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
import TwoGates from './TwoGates.vue';
import ActForm from '../legal/ActForm.vue';
import PlainForm from '../legal/PlainForm.vue';
import Tile from '../layout/Tile.vue';
import UiButton from '../UiButton.vue';
import { auth as authApi } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

defineProps({ grips: { type: Object, default: () => ({}) } });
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
    : { key: 'code', type: 'code', oneTime: true, label: t('auth.code'), hint: t('reauth.codeHint'), required: true, wide: true }));
const shown = computed(() => ({ key: 'code', type: 'code', oneTime: true, label: word('code'), hint: word('codeHint'), required: true, wide: true }));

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
    <Tile rank="lead" :title="t('settings.twoFactor')" :wide="8" :grips="grips">
        <RecoveryCodes v-if="codes" :codes="codes" :say="word">
            <UiButton variant="primary" size="sm" @click="codes = null">{{ word('kept') }}</UiButton>
        </RecoveryCodes>

        <div v-else class="second">
            <!-- The answer first, in a word where a page's figure stands; what it means reads under it. -->
            <p class="second__word">{{ t(auth.twoFactorEnabled ? 'settings.twoFactorOn' : 'settings.twoFactorOff') }}</p>

            <template v-if="enrolment">
                <p class="second__lead">{{ word('add') }}</p>
                <AuthenticatorSetup :enrolment="enrolment" :say="word" />
                <PlainForm class="second__form" :action="word('finish')" :fields="[shown]" :send="authApi.twoFactorConfirm" @done="done">
                    <template #aside><UiButton variant="ghost" @click="enrolment = null">{{ t('app.cancel') }}</UiButton></template>
                </PlainForm>
            </template>

            <template v-else>
                <p class="second__lead">{{ word(auth.twoFactorEnabled ? 'whenOn' : 'whenOff') }}</p>
                <TwoGates class="second__drawing" :second="Boolean(auth.twoFactorEnabled)" />
                <p v-if="auth.twoFactorEnabled && left !== null" class="second__left" :class="{ 'second__left--none': left === 0 }">
                    {{ left === 0 ? word('noneLeft') : tn('settings.secondFactor.left', left) }}
                </p>
                <div class="second__acts">
                    <UiButton v-if="!auth.twoFactorEnabled" variant="signal" @click="ask('on')">{{ t('settings.enableTwoFactor') }}</UiButton>
                    <template v-else>
                        <UiButton :variant="left === 0 ? 'primary' : 'secondary'" @click="ask('codes')">{{ t('settings.regenerate') }}</UiButton>
                        <UiButton variant="danger-quiet" @click="ask('off')">{{ word('off') }}</UiButton>
                    </template>
                </div>
            </template>
        </div>

        <ActForm v-if="asking" open size="sm" v-bind="acts[asking]" @done="done" @close="asking = null">
            <template v-if="asking !== 'on'" #after>
                <button type="button" class="second__switch" @click="byRecoveryCode = !byRecoveryCode">
                    {{ t(byRecoveryCode ? 'reauth.useCode' : 'reauth.useRecovery') }}
                </button>
            </template>
        </ActForm>
    </Tile>
</template>

<style scoped>
.second { display: flex; flex-direction: column; gap: var(--space-3); block-size: 100%; }
.second p { margin: 0; }
.second__word { max-inline-size: calc(100% - var(--reach, 0px)); font-size: var(--type-6); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.second__lead { max-width: 60ch; color: var(--text-2); }
.second__drawing { max-inline-size: 720px; margin: auto; padding-block: var(--space-3); }
.second__left { font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.second__left--none { color: var(--critical); }
.second__form { max-width: 22rem; }
.second__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.second__switch {
    justify-self: start;
    min-height: 32px;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-1);
    text-decoration: underline;
    cursor: pointer;
}
</style>
