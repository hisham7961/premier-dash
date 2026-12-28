<script setup>
/*
 * Somebody invited from outside chooses their first password.
 *
 * The link works once. Whose account it is comes from the server and is not in the link, and a link
 * that cannot be used gets one sentence whatever the reason. Nothing here signs anybody in: the
 * name and the password go into the sign-in page like everybody's.
 */
import { computed, nextTick, onMounted, ref } from 'vue';
import UiButton from '../components/UiButton.vue';
import { formatDateTime } from '../lib/format.js';
import NewPassword from './NewPassword.vue';
import OutsideFrame from './OutsideFrame.vue';
import SignsInAs from './SignsInAs.vue';
import { either, locale, say, suggest } from './language.js';
import { ask, Refused } from './request.js';
import { forgetSecret, takeSecret } from './secret.js';

const token = takeSecret();

const invited = ref(null);
const refusal = ref(null);
const ready = ref(null);
const looking = ref(true);

const password = ref('');
const again = ref('');
const fields = ref(null);
const sending = ref(false);
const wrong = ref(null);

async function look() {
    looking.value = true;
    refusal.value = null;

    try {
        invited.value = (await ask('/auth/invitation/look', { method: 'POST', body: { token } })).data;
        suggest(invited.value.locale);
    } catch (cause) {
        refusal.value = cause;
    } finally {
        looking.value = false;
    }
}

onMounted(() => (token ? look() : (looking.value = false)));

const refused = computed(() => {
    if (!token) return say('frame.halfALink');

    return refusal.value?.sentence ?? null;
});

async function send() {
    wrong.value = null;
    if (!fields.value.agrees()) return;

    sending.value = true;

    try {
        ready.value = await ask('/auth/invitation', {
            method: 'POST',
            body: { token, password: password.value, password_confirmation: again.value },
        });
        forgetSecret();
        password.value = '';
        again.value = '';
        await nextTick();
        document.getElementById('sign-in')?.focus();
    } catch (cause) {
        // The link ran out or was used while this page stood open: there is no form to go back to.
        if (cause instanceof Refused && cause.status === 404) refusal.value = cause;
        else wrong.value = cause;
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <OutsideFrame
        :title="say('invitation.title')"
        :lead="ready ? null : say('invitation.lead', { name: invited?.name ?? '' })"
        :waiting="looking"
        :refused="refused"
        :passes="refusal?.passes"
        @retry="look"
    >
        <div v-if="ready" class="invitation" role="status">
            <p class="t-body invitation__said">{{ either(ready.meta?.message, ready.meta?.message_ar) }}</p>
            <SignsInAs :name="ready.data?.signs_in_as" go />
        </div>

        <form v-else class="invitation" @submit.prevent="send">
            <SignsInAs :name="invited?.signs_in_as" />

            <NewPassword
                ref="fields"
                v-model="password"
                v-model:again="again"
                :policy="invited?.password_policy"
                :signs-in-as="invited?.signs_in_as"
                :error="wrong?.about('password')"
            />

            <p v-if="wrong && !wrong.about('password')" class="t-body-sm invitation__wrong" role="alert">{{ wrong.sentence }}</p>

            <UiButton type="submit" variant="primary" block :loading="sending" :disabled="!password || !again">
                {{ say('invitation.send') }}
            </UiButton>

            <p class="t-body-sm invitation__until">{{ say('invitation.until', { when: formatDateTime(invited?.expires_at, locale) }) }}</p>
        </form>
    </OutsideFrame>
</template>

<style scoped>
.invitation {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
}
.invitation__said,
.invitation__until,
.invitation__wrong {
    margin: 0;
}
.invitation__until {
    color: var(--text-muted);
}
.invitation__wrong {
    color: var(--danger-text);
}
</style>
