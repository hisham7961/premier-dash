<script setup>
/*
 * Somebody who lost their phone and their recovery codes comes back into their account.
 *
 * Their password first, which uses the link up, then a new authenticator, and then the new recovery
 * codes, said once. There is no other order and no step that can be left out, and nothing here signs
 * anybody in: that is done on the sign-in page like everybody's, with the new authenticator.
 *
 * Where they choose a new password, the six digits that whoever checked them told them come before it.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import Progression from '../components/ui/Progression.vue';
import SecretInput from '../components/ui/SecretInput.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiIcon from '../components/UiIcon.vue';
import CodeInput from '../components/ui/CodeInput.vue';
import UiInput from '../components/UiInput.vue';
import AuthenticatorSetup from '../components/access/AuthenticatorSetup.vue';
import RecoveryCodes from '../components/access/RecoveryCodes.vue';
import { formatDateTime } from '../lib/format.js';
import NewPassword from './NewPassword.vue';
import OutsideFrame from './OutsideFrame.vue';
import SignsInAs from './SignsInAs.vue';
import { either, locale, say, secretWords, suggest } from './language.js';
import { ask } from './request.js';
import { exchangedSecret, exchangeSecret, forgetSecret, takeSecret } from './secret.js';

const token = takeSecret();
/** What goes on in place of the link once it is used up. It reaches the new authenticator and nothing else. */
let session = exchangedSecret();

const looking = ref(true);
const refusal = ref(null);

/** What is known of the link, until it is used. */
const behind = ref(null);
/** The new authenticator, while it is being set up. */
const enrolment = ref(null);
/** The answer that ends it, with the new recovery codes. Held by this page and by nothing else. */
const done = ref(null);

const send = async (path, body) => ask(`/auth/recovery/${path}`, { method: 'POST', body });

async function open() {
    looking.value = true;
    refusal.value = null;

    try {
        if (session) {
            enrolment.value = (await send('enrolment', { session })).data;
        } else {
            behind.value = (await send('look', { token })).data;
            suggest(behind.value.locale);
            waitForIt();
        }
    } catch (cause) {
        refusal.value = cause;
    } finally {
        looking.value = false;
    }
}

onMounted(() => (token || session ? open() : (looking.value = false)));

const refused = computed(() => (token || session ? refusal.value?.sentence ?? null : say('frame.halfALink')));

/* ── Before it works ────────────────────────────────────────────────────────────────────── */

const SECOND = 1000;
let timer = null;
const checking = ref(false);

/** Asks again when the time comes, and never in a rush: the clock of the device may be wrong. */
function waitForIt() {
    clearTimeout(timer);
    if (behind.value.works_now) return;

    const left = new Date(behind.value.usable_from) - Date.now() + SECOND;
    timer = setTimeout(lookAgain, Math.min(Math.max(left, 15 * SECOND), 300 * SECOND));
}

async function lookAgain() {
    checking.value = true;

    try {
        behind.value = (await send('look', { token })).data;
    } catch (cause) {
        // Not reached just now: what was said before still stands.
        if (!cause.passes) refusal.value = cause;
    } finally {
        checking.value = false;
    }

    waitForIt();
}

onBeforeUnmount(() => clearTimeout(timer));

/* ── The two steps ──────────────────────────────────────────────────────────────────────── */

const number = ref('');
const password = ref('');
const again = ref('');
const code = ref('');
const fields = ref(null);
const sending = ref(false);
const wrong = ref(null);

const choosesPassword = computed(() => behind.value?.password_mode === 'set');
const filledIn = computed(() => Boolean(password.value) && (!choosesPassword.value || Boolean(number.value.trim() && again.value)));

/** What was wrong with the digits, which is said under them and not at the end. */
const numberWrong = computed(() => wrong.value?.about('spoken_number') ?? (wrong.value?.is('spoken_number_wrong') ? wrong.value.sentence : null));
const saidAtTheEnd = computed(() => (wrong.value && !numberWrong.value && !wrong.value.about('password') ? wrong.value.sentence : null));

/** Sends one step. A link or a session that ran out while the page stood open has no form to go back to. */
async function step(request, focus) {
    wrong.value = null;
    sending.value = true;

    try {
        await request();
        await nextTick();
        document.getElementById(focus)?.focus();
    } catch (cause) {
        if (cause.status === 404) refusal.value = cause;
        else wrong.value = cause;
    } finally {
        sending.value = false;
    }
}

function begin() {
    if (choosesPassword.value && !fields.value.agrees()) return;

    step(async () => {
        const chosen = choosesPassword.value ? { password_confirmation: again.value, spoken_number: number.value } : {};
        const { session: given, ...rest } = (await send('begin', { token, password: password.value, ...chosen })).data;
        session = given;
        exchangeSecret(given);
        number.value = '';
        password.value = '';
        again.value = '';
        enrolment.value = rest;
    }, 'scan');
}

function finish() {
    step(async () => {
        done.value = await send('finish', { session, code: code.value.replace(/\s/g, '') });
        forgetSecret();
        enrolment.value = null;
    }, 'codes');
}

const word = (name) => say(`recover.${name}`);

/** Where on the way somebody is: the password, the new authenticator, and the codes that end it. */
const steps = computed(() => {
    const at = done.value ? 2 : enrolment.value ? 1 : 0;

    return ['stepPassword', 'stepApp', 'stepCodes'].map((key, nth) => ({ key, label: word(key), at: nth < at || done.value ? 'done' : nth === at ? 'part' : 'none' }));
});

const lead = computed(() => {
    if (done.value) return null;
    if (enrolment.value) return say('recover.add');

    return behind.value?.works_now ? say('recover.lead', { name: behind.value.name }) : null;
});
</script>

<template>
  <OutsideFrame :title="say('recover.title')" :lead="lead" :waiting="looking" :refused="refused" :passes="refusal?.passes" @retry="open">
    <Progression v-if="done || enrolment || behind?.works_now" :label="say('recover.steps')" :steps="steps" />

    <div v-if="done" class="asked">
      <p role="status">{{ either(done.meta.message, done.meta.message_ar) }}</p>
      <RecoveryCodes :codes="done.data.recovery_codes" :say="word" heading="h2" />
      <SignsInAs :name="done.data.signs_in_as" go />
    </div>

    <form v-else-if="enrolment" class="asked" @submit.prevent="finish">
      <AuthenticatorSetup :enrolment="enrolment" :say="word" heading="h2" />

      <UiField :label="say('recover.code')" for-id="code" :hint="say('recover.codeHint')" :error="wrong?.sentence" required>
        <CodeInput id="code" v-model="code" :invalid="Boolean(wrong)" />
      </UiField>
      <UiButton type="submit" variant="signal" size="lg" block :loading="sending" :disabled="!code">{{ say('recover.finish') }}</UiButton>
      <p class="asked__quiet">{{ say('recover.before', { when: formatDateTime(enrolment.expires_at, locale) }) }}</p>
    </form>

    <!-- Too early: the hour leads, and for whoever holds the account and asked for nothing the way to stop it is as near as the other. -->
    <div v-else-if="!behind?.works_now" class="asked">
      <div class="from" role="status">
        <p class="from__name">{{ say('recover.worksFrom') }}</p>
        <p class="from__when">{{ formatDateTime(behind?.usable_from, locale) }}</p>
        <p>{{ say('recover.early') }}</p>
      </div>
      <p class="asked__quiet">{{ say('recover.stay') }}</p>
      <UiButton block :loading="checking" @click="lookAgain">{{ say('recover.look') }}</UiButton>
      <a class="asked__way" href="/recover/stop">{{ say('recover.notMe') }}</a>
    </div>

    <form v-else class="asked" @submit.prevent="begin">
      <SignsInAs :name="behind.signs_in_as" />

      <UiField v-if="choosesPassword" :label="say('recover.number')" for-id="number" :hint="say('recover.numberHint')" :error="numberWrong" required>
        <UiInput id="number" v-model="number" inputmode="numeric" autocomplete="off" numeric :invalid="Boolean(numberWrong)" />
      </UiField>
      <NewPassword
        v-if="choosesPassword"
        ref="fields"
        v-model="password"
        v-model:again="again"
        :policy="behind.password_policy"
        :signs-in-as="behind.signs_in_as"
        :error="wrong?.about('password')"
      />
      <template v-else>
        <input class="sr-only" type="text" name="username" autocomplete="username" :value="behind.signs_in_as" readonly tabindex="-1" aria-hidden="true" />
        <UiField :label="say('recover.password')" for-id="password" required>
          <SecretInput id="password" v-model="password" autocomplete="current-password" :words="secretWords" :invalid="Boolean(wrong)" />
        </UiField>
      </template>

      <p v-if="saidAtTheEnd" class="asked__said asked__said--wrong" role="alert"><UiIcon name="alert" :size="18" /><span>{{ saidAtTheEnd }}</span></p>

      <UiButton type="submit" variant="signal" size="lg" block :loading="sending" :disabled="!filledIn">{{ say('recover.next') }}</UiButton>
      <p class="asked__quiet">{{ say('invitation.until', { when: formatDateTime(behind.expires_at, locale) }) }}</p>
      <a class="asked__way" href="/recover/stop">{{ say('recover.notMe') }}</a>
    </form>
  </OutsideFrame>
</template>

<style scoped>
.from { display: grid; gap: var(--space-2); padding: var(--space-5); border-radius: var(--corner-inner); background: var(--control); }
.from__name { color: var(--text-3); font-size: var(--type-1); }
.from__when { margin-block-end: var(--space-2); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
</style>
