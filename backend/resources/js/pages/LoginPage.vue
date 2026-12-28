<script setup>
/*
 * Sign-in, including the second factor.
 *
 * There is no "create an account" link and there never will be: accounts are created by the
 * owner in Administration. The screen says so, so an invited colleague is not left looking
 * for a registration form that does not exist.
 *
 * It asks one thing at a time. What went wrong stands over the button that sends it again, with the way on beside it, and never
 * says whether an account exists: the sentence is the server's, and it is the same for a name nobody has.
 */
import { computed, nextTick, onMounted, ref } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import EntranceFrame from '../components/frame/EntranceFrame.vue';
import CodeInput from '../components/ui/CodeInput.vue';
import SecretInput from '../components/ui/SecretInput.vue';
import UiIcon from '../components/UiIcon.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import { useAuthStore } from '../stores/auth.js';
import { useI18n, LOCALES } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';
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

/** The hour of whoever sits here, by their own clock. */
const now = new Date();
const early = now.getHours() >= 4 && now.getHours() < 12;

const stage = computed(() => (auth.twoFactorChallenge ? 'two-factor' : 'password'));

/** The words of the boxes for a password, which know no dictionary of their own. */
const secretWords = computed(() => ({ show: t('auth.show'), hide: t('auth.hide'), caps: t('auth.caps'), arabic: t('auth.arabicKeys') }));

/** The box that is asked for now has the keyboard, and what stands in it is marked, so that typing it again replaces it. */
async function goTo(id) {
    await nextTick();
    const box = document.getElementById(id);
    box?.focus?.();
    box?.select?.();
}

/** A phone is not asked to open its keyboard over a page nobody has read yet. */
onMounted(() => { if (window.matchMedia('(pointer: fine)').matches) goTo(stage.value === 'password' ? 'email' : 'code'); });

/** Another account, or the same one again after the second step ran out. */
function startAgain() {
    auth.twoFactorChallenge = null;
    password.value = '';
    code.value = '';
    recoveryCode.value = '';
    useRecovery.value = false;
    formError.value = null;
    fieldErrors.value = {};
    inRecovery.value = false;
    goTo('email');
}

function otherWay() {
    useRecovery.value = !useRecovery.value;
    formError.value = null;
    fieldErrors.value = {};
    goTo(useRecovery.value ? 'recovery' : 'code');
}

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
        if (result.twoFactorRequired) goTo('code');
        else router.push(route.query.next ?? '/');
    } catch (cause) {
        handleError(cause);
        goTo(fieldErrors.value.email ? 'email' : 'password');
    } finally {
        busy.value = false;
    }
}

async function submitTwoFactor() {
    // The code is sent by itself with its last digit, and Enter may follow at once.
    if (busy.value) return;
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
        goTo(useRecovery.value ? 'recovery' : 'code');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
  <EntranceFrame :name="t('app.name')" :notice="t('auth.privateNotice')" :greeting="t(early ? 'auth.morning' : 'auth.evening')" :day="formatDate(now, locale)" :languages="LOCALES" :locale="locale" :label="t('app.language')" @choose="setLocale">
    <form v-if="stage === 'password'" class="asked" @submit.prevent="submitPassword">
      <h1 class="asked__title">{{ t('auth.signIn') }}</h1>

      <!-- Why you are looking at this screen rather than the page you were on. -->
      <p v-if="auth.endedReason === 'expired'" class="asked__said" role="status">
        <UiIcon name="pending" :size="18" /><span>{{ returning ? t('auth.sessionEndedReturning') : t('auth.sessionEnded') }}</span>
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
        <UiInput id="email" v-model="email" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" :invalid="Boolean(fieldErrors.email)" />
      </UiField>

      <UiField :label="t('auth.password')" for-id="password" :error="fieldErrors.password" required>
        <SecretInput id="password" v-model="password" autocomplete="current-password" :words="secretWords" :invalid="Boolean(fieldErrors.password)" />
      </UiField>

      <div v-if="formError" class="asked__said asked__said--wrong" role="alert">
        <UiIcon name="alert" :size="18" />
        <span>{{ formError }}
          <!-- A page of its own and not a route: it stands outside the application, for somebody without a session. -->
          <a v-if="inRecovery" class="asked__way" href="/recover/stop">{{ t('auth.stopRecovery') }}</a>
        </span>
      </div>

      <UiButton type="submit" variant="signal" size="lg" block :loading="busy">
        {{ busy ? t('auth.signingIn') : t('auth.signIn') }}
      </UiButton>
    </form>

    <form v-else class="asked" @submit.prevent="submitTwoFactor">
      <div class="asked__head">
        <h1 class="asked__title">{{ t('auth.twoFactorTitle') }}</h1>
        <!-- Which account this is, as it was typed, and the way back to the step before. -->
        <p class="asked__who"><bdi>{{ email }}</bdi><button type="button" class="asked__way" @click="startAgain">{{ t('auth.asAnother') }}</button></p>
      </div>

      <UiField v-if="!useRecovery" :label="t('auth.code')" for-id="code" :error="fieldErrors.code" :hint="t('auth.twoFactorHint')" required>
        <CodeInput id="code" v-model="code" :invalid="Boolean(fieldErrors.code)" @full="submitTwoFactor" />
      </UiField>

      <UiField v-else :label="t('auth.recoveryCode')" for-id="recovery" :error="fieldErrors.recovery_code" required>
        <UiInput id="recovery" v-model="recoveryCode" autocomplete="off" autocapitalize="none" spellcheck="false" :invalid="Boolean(fieldErrors.recovery_code)" />
      </UiField>

      <div v-if="formError" class="asked__said asked__said--wrong" role="alert">
        <UiIcon name="alert" :size="18" />
        <span>{{ formError }}
          <a v-if="inRecovery" class="asked__way" href="/recover/stop">{{ t('auth.stopRecovery') }}</a>
        </span>
      </div>

      <UiButton type="submit" variant="signal" size="lg" block :loading="busy">{{ t('auth.verify') }}</UiButton>

      <div class="else">
        <button type="button" class="asked__way" @click="otherWay">{{ useRecovery ? t('auth.useCode') : t('auth.useRecovery') }}</button>
        <details>
          <summary>{{ t('auth.lostBoth') }}</summary>
          <p>{{ t('auth.lostBothBody') }}</p>
        </details>
      </div>
    </form>
  </EntranceFrame>
</template>

<style scoped>
.else { display: grid; gap: var(--space-2); }
.else details { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.else summary { min-height: 40px; align-content: center; color: var(--text); }
</style>
