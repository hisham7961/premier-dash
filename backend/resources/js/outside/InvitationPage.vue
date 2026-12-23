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
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import { formatDateTime, formatList } from '../lib/format.js';
import OutsideFrame from './OutsideFrame.vue';
import { count, either, locale, say, suggest } from './language.js';
import { ask, Refused } from './request.js';
import { forgetSecret, takeSecret } from './secret.js';

const token = takeSecret();

const invited = ref(null);
const refusal = ref(null);
const ready = ref(null);
const looking = ref(true);

const password = ref('');
const again = ref('');
const shown = ref(false);
const sending = ref(false);
const wrong = ref(null);
const differs = ref(false);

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

/** What the password has to be, said before it is typed and not after it is refused. */
const asked = computed(() => {
    const policy = invited.value?.password_policy ?? {};
    const length = count('invitation.atLeast', policy.min_length ?? 1);
    const parts = ['require_letters', 'require_mixed_case', 'require_numbers', 'require_symbols']
        .filter((part) => policy[part])
        .map((part) => say(`invitation.${part}`));

    return parts.length ? say('invitation.with', { length, parts: formatList(parts, locale.value) }) : length;
});

async function send() {
    wrong.value = null;
    differs.value = password.value !== again.value;
    if (differs.value) return;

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
            <dl class="invitation__who">
                <dt class="t-label">{{ say('invitation.signsInAs') }}</dt>
                <dd><bdi>{{ ready.data?.signs_in_as }}</bdi></dd>
            </dl>
            <a id="sign-in" class="invitation__go" href="/login">{{ say('invitation.signIn') }}</a>
        </div>

        <form v-else class="invitation" @submit.prevent="send">
            <dl class="invitation__who">
                <dt class="t-label">{{ say('invitation.signsInAs') }}</dt>
                <dd><bdi>{{ invited?.signs_in_as }}</bdi></dd>
            </dl>

            <!-- For a password manager, which keeps a password under the name that stands beside it. -->
            <input class="sr-only" type="text" name="username" autocomplete="username" :value="invited?.signs_in_as" readonly tabindex="-1" aria-hidden="true" />

            <UiField :label="say('invitation.password')" for-id="password" :hint="asked" :error="wrong?.about('password')" required>
                <UiInput
                    id="password"
                    v-model="password"
                    :type="shown ? 'text' : 'password'"
                    autocomplete="new-password"
                    :invalid="Boolean(wrong?.about('password'))"
                />
            </UiField>

            <UiField :label="say('invitation.again')" for-id="again" :error="differs ? say('invitation.different') : null" required>
                <UiInput
                    id="again"
                    v-model="again"
                    :type="shown ? 'text' : 'password'"
                    autocomplete="new-password"
                    :invalid="differs"
                    @update:model-value="differs = false"
                />
            </UiField>

            <label class="invitation__show t-body-sm">
                <input v-model="shown" type="checkbox" />
                {{ say('invitation.show') }}
            </label>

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
    gap: 16px;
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
.invitation__who {
    margin: 0;
    padding: 12px 14px;
    border-radius: var(--radius-md);
    background: var(--surface-sunken);
}
.invitation__who dt {
    color: var(--text-muted);
}
.invitation__who dd {
    margin: 2px 0 0;
    font-weight: 600;
    overflow-wrap: anywhere;
}
.invitation__show {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 32px;
    color: var(--text-muted);
}
.invitation__show input {
    width: 18px;
    height: 18px;
    margin: 0;
    accent-color: var(--brand-fill);
}
.invitation__go {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding-inline: 16px;
    border-radius: var(--radius-md);
    background: var(--brand-fill);
    color: var(--text-on-brand);
    font-weight: 600;
    text-decoration: none;
}
.invitation__go:hover {
    background: var(--brand-fill-hover);
}
</style>
