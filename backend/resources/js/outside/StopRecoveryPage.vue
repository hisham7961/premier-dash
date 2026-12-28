<script setup>
/*
 * "I did not ask to be let back in."
 *
 * For whoever holds the account while somebody else is recovering it. Every session they had was ended,
 * so they show that it is theirs with what they sign in with. It stops the recovery and does nothing
 * else: nobody is signed in by it.
 */
import { computed, nextTick, ref } from 'vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import OutsideFrame from './OutsideFrame.vue';
import { either, say } from './language.js';
import { ask } from './request.js';

const name = ref('');
const password = ref('');
const code = ref('');
const recoveryCode = ref('');
const byRecoveryCode = ref(false);

const sending = ref(false);
const wrong = ref(null);
const answer = ref(null);

const filled = computed(() => Boolean(name.value.trim() && password.value && (byRecoveryCode.value ? recoveryCode.value : code.value).trim()));

async function stop() {
    wrong.value = null;
    sending.value = true;

    try {
        answer.value = await ask('/auth/recovery/contest', {
            method: 'POST',
            body: {
                email: name.value.trim(),
                password: password.value,
                ...(byRecoveryCode.value ? { recovery_code: recoveryCode.value.trim() } : { code: code.value.replace(/\s/g, '') }),
            },
        });
        password.value = '';
        code.value = '';
        recoveryCode.value = '';
        await nextTick();
        document.getElementById('sign-in')?.focus();
    } catch (cause) {
        wrong.value = cause;
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <OutsideFrame :title="say('stop.title')" :lead="answer ? null : say('stop.lead')">
        <div v-if="answer" class="stop">
            <p class="t-body" role="status">{{ either(answer.meta.message, answer.meta.message_ar) }}</p>
            <p v-if="answer.data.stopped" class="t-body-sm stop__quiet">{{ say('stop.after') }}</p>
            <a id="sign-in" class="stop__go" href="/login">{{ say('invitation.signIn') }}</a>
        </div>

        <form v-else class="stop" @submit.prevent="stop">
            <UiField :label="say('stop.name')" for-id="name" :error="wrong?.about('email')" required>
                <UiInput id="name" v-model="name" autocomplete="username" />
            </UiField>
            <UiField :label="say('stop.password')" for-id="password" :error="wrong?.about('password')" required>
                <UiInput id="password" v-model="password" type="password" autocomplete="current-password" />
            </UiField>

            <UiField v-if="byRecoveryCode" :label="say('stop.recoveryCode')" for-id="recovery" :error="wrong?.about('recovery_code')" required>
                <UiInput id="recovery" v-model="recoveryCode" autocomplete="off" />
            </UiField>
            <UiField v-else :label="say('stop.code')" for-id="code" :error="wrong?.about('code')" required>
                <UiInput id="code" v-model="code" inputmode="numeric" autocomplete="one-time-code" numeric />
            </UiField>
            <button type="button" class="stop__other" @click="byRecoveryCode = !byRecoveryCode">
                {{ say(byRecoveryCode ? 'stop.useCode' : 'stop.useRecovery') }}
            </button>

            <p v-if="wrong && !wrong.payload?.errors" class="t-body-sm stop__wrong" role="alert">{{ wrong.sentence }}</p>

            <UiButton type="submit" variant="primary" block :loading="sending" :disabled="!filled">{{ say('stop.send') }}</UiButton>
            <p class="t-body-sm stop__quiet">{{ say('stop.neither') }}</p>
        </form>
    </OutsideFrame>
</template>

<style scoped>
.stop {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
}
.stop p {
    margin: 0;
}
.stop__quiet {
    color: var(--text-muted);
}
.stop__wrong {
    color: var(--danger-text);
}
.stop__other {
    align-self: flex-start;
    min-height: 32px;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--brand-ink);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    cursor: pointer;
}
.stop__go {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding-inline: var(--space-4);
    border-radius: var(--radius-md);
    background: var(--brand-fill);
    color: var(--text-on-brand);
    font-weight: 500;
    text-decoration: none;
}
</style>
