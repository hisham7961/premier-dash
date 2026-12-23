<script setup>
/*
 * Somebody who lost their phone and their recovery codes comes back into their account.
 *
 * Their password first, which uses the link up, then a new authenticator, and then the new recovery
 * codes, said once. There is no other order and no step that can be left out, and nothing here signs
 * anybody in: that is done on the sign-in page like everybody's, with the new authenticator.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import { formatDateTime } from '../lib/format.js';
import CopyButton from './CopyButton.vue';
import NewPassword from './NewPassword.vue';
import OutsideFrame from './OutsideFrame.vue';
import QrPicture from './QrPicture.vue';
import SignsInAs from './SignsInAs.vue';
import { either, locale, say, suggest } from './language.js';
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

const password = ref('');
const again = ref('');
const shown = ref(false);
const code = ref('');
const fields = ref(null);
const sending = ref(false);
const wrong = ref(null);

const choosesPassword = computed(() => behind.value?.password_mode === 'set');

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
        const chosen = choosesPassword.value ? { password_confirmation: again.value } : {};
        const { session: given, ...rest } = (await send('begin', { token, password: password.value, ...chosen })).data;
        session = given;
        exchangeSecret(given);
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

/** In fours, which is how somebody reads it over to another screen. */
const key = computed(() => enrolment.value?.secret.match(/.{1,4}/g).join(' '));

const lead = computed(() => {
    if (done.value) return null;
    if (enrolment.value) return say('recover.add');

    return behind.value?.works_now ? say('recover.lead', { name: behind.value.name }) : null;
});
</script>

<template>
    <OutsideFrame :title="say('recover.title')" :lead="lead" :waiting="looking" :refused="refused" :passes="refusal?.passes" @retry="open">
        <div v-if="done" class="recover">
            <p class="t-body" role="status">{{ either(done.meta.message, done.meta.message_ar) }}</p>
            <section class="recover__codes" aria-labelledby="codes">
                <h2 id="codes" class="t-label" tabindex="-1">{{ say('recover.keep') }}</h2>
                <p class="t-body-sm">{{ say('recover.keepLead') }}</p>
                <ul dir="ltr" class="mono">
                    <li v-for="one in done.data.recovery_codes" :key="one">{{ one }}</li>
                </ul>
                <CopyButton :text="done.data.recovery_codes.join('\n')" :label="say('recover.copyCodes')" />
            </section>
            <SignsInAs :name="done.data.signs_in_as" go />
        </div>

        <form v-else-if="enrolment" class="recover" @submit.prevent="finish">
            <div class="recover__add">
                <h2 id="scan" class="t-label" tabindex="-1">{{ say('recover.scan') }}</h2>
                <QrPicture :svg="enrolment.qr_svg" :alt="say('recover.picture')" />
            </div>
            <div class="recover__add">
                <h2 class="t-label">{{ say('recover.key') }}</h2>
                <p class="mono recover__key" dir="ltr">{{ key }}</p>
                <p class="t-body-sm recover__quiet">{{ say('recover.keyHint') }}</p>
                <CopyButton :text="enrolment.secret" :label="say('recover.copyKey')" />
            </div>

            <UiField :label="say('recover.code')" for-id="code" :hint="say('recover.codeHint')" :error="wrong?.sentence" required>
                <UiInput id="code" v-model="code" inputmode="numeric" autocomplete="one-time-code" numeric :invalid="Boolean(wrong)" />
            </UiField>
            <UiButton type="submit" variant="primary" block :loading="sending" :disabled="!code">{{ say('recover.finish') }}</UiButton>
            <p class="t-body-sm recover__quiet">{{ say('recover.before', { when: formatDateTime(enrolment.expires_at, locale) }) }}</p>
        </form>

        <div v-else-if="!behind?.works_now" class="recover">
            <p class="t-body" role="status">{{ say('recover.early', { when: formatDateTime(behind?.usable_from, locale) }) }}</p>
            <p class="t-body-sm recover__quiet">{{ say('recover.stay') }}</p>
            <UiButton block :loading="checking" @click="lookAgain">{{ say('recover.look') }}</UiButton>
            <a class="recover__stop" href="/recover/stop">{{ say('recover.notMe') }}</a>
        </div>

        <form v-else class="recover" @submit.prevent="begin">
            <SignsInAs :name="behind.signs_in_as" />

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
                    <UiInput id="password" v-model="password" :type="shown ? 'text' : 'password'" autocomplete="current-password" :invalid="Boolean(wrong)" />
                </UiField>
                <label class="recover__show t-body-sm">
                    <input v-model="shown" type="checkbox" />
                    {{ say('invitation.show') }}
                </label>
            </template>

            <p v-if="wrong && !wrong.about('password')" class="t-body-sm recover__wrong" role="alert">{{ wrong.sentence }}</p>

            <UiButton type="submit" variant="primary" block :loading="sending" :disabled="!password || (choosesPassword && !again)">{{ say('recover.next') }}</UiButton>
            <p class="t-body-sm recover__quiet">{{ say('invitation.until', { when: formatDateTime(behind.expires_at, locale) }) }}</p>
            <a class="recover__stop" href="/recover/stop">{{ say('recover.notMe') }}</a>
        </form>
    </OutsideFrame>
</template>

<style scoped>
.recover,
.recover__codes,
.recover__add {
    display: flex;
    flex-direction: column;
    gap: 16px;
}
.recover__codes,
.recover__add {
    align-items: flex-start;
    gap: 8px;
}
.recover p,
.recover h2,
.recover ul {
    margin: 0;
}
.recover h2:focus {
    outline: none;
}
.recover__codes {
    padding: 14px;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
}
.recover__codes ul {
    align-self: stretch;
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(9.5rem, 1fr));
    gap: 6px 16px;
    margin-block: 4px;
    padding: 0;
    list-style: none;
    font-size: 15px;
}
.recover__key {
    align-self: stretch;
    padding: 10px 12px;
    border-radius: var(--radius-md);
    background: var(--surface-sunken);
    font-size: 15px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}
.recover__quiet {
    color: var(--text-muted);
}
.recover__wrong {
    color: var(--danger-text);
}
.recover__show {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 32px;
    color: var(--text-muted);
}
.recover__show input {
    width: 18px;
    height: 18px;
    margin: 0;
    accent-color: var(--brand-fill);
}
.recover__stop {
    align-self: flex-start;
    padding-block: 6px;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--brand-ink);
}
</style>
