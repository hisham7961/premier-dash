<script setup>
/*
 * "I did not ask to be let back in."
 *
 * For whoever holds the account while somebody else is recovering it. Every session they had was ended,
 * so they show that it is theirs with what they sign in with. It stops the recovery and does nothing
 * else: nobody is signed in by it.
 */
import { computed, nextTick, ref } from 'vue';
import SecretInput from '../components/ui/SecretInput.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiIcon from '../components/UiIcon.vue';
import CodeInput from '../components/ui/CodeInput.vue';
import UiInput from '../components/UiInput.vue';
import OutsideFrame from './OutsideFrame.vue';
import { either, say, secretWords } from './language.js';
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

async function otherWay() {
    byRecoveryCode.value = !byRecoveryCode.value;
    await nextTick();
    document.getElementById(byRecoveryCode.value ? 'recovery' : 'code')?.focus();
}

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
    <div v-if="answer" class="asked">
      <p role="status">{{ either(answer.meta.message, answer.meta.message_ar) }}</p>
      <p v-if="answer.data.stopped">{{ say('stop.after') }}</p>
      <a id="sign-in" class="go" href="/login">{{ say('invitation.signIn') }}</a>
    </div>

    <form v-else class="asked" @submit.prevent="stop">
      <UiField :label="say('stop.name')" for-id="name" :error="wrong?.about('email')" required>
        <UiInput id="name" v-model="name" autocomplete="username" autocapitalize="none" spellcheck="false" :invalid="Boolean(wrong?.about('email'))" />
      </UiField>
      <UiField :label="say('stop.password')" for-id="password" :error="wrong?.about('password')" required>
        <SecretInput id="password" v-model="password" autocomplete="current-password" :words="secretWords" :invalid="Boolean(wrong?.about('password'))" />
      </UiField>

      <div class="proof">
        <UiField v-if="byRecoveryCode" :label="say('stop.recoveryCode')" for-id="recovery" :error="wrong?.about('recovery_code')" required>
          <UiInput id="recovery" v-model="recoveryCode" autocomplete="off" autocapitalize="none" spellcheck="false" :invalid="Boolean(wrong?.about('recovery_code'))" />
        </UiField>
        <UiField v-else :label="say('stop.code')" for-id="code" :error="wrong?.about('code')" required>
          <CodeInput id="code" v-model="code" :invalid="Boolean(wrong?.about('code'))" />
        </UiField>
        <button type="button" class="asked__way" @click="otherWay">{{ say(byRecoveryCode ? 'stop.useCode' : 'stop.useRecovery') }}</button>
      </div>

      <p v-if="wrong && !wrong.payload?.errors" class="asked__said asked__said--wrong" role="alert"><UiIcon name="alert" :size="18" /><span>{{ wrong.sentence }}</span></p>

      <UiButton type="submit" variant="signal" size="lg" block :loading="sending" :disabled="!filled">{{ say('stop.send') }}</UiButton>
      <p class="asked__quiet">{{ say('stop.neither') }}</p>
    </form>
  </OutsideFrame>
</template>

<style scoped>
/* Either of the two proves the same, so the way from one to the other stands under it and not among the acts. */
.proof { display: grid; gap: var(--space-1); }
.go { display: flex; align-items: center; justify-content: center; min-height: 52px; border-radius: var(--corner-pill); background: var(--signal); color: var(--on-signal); font-weight: var(--weight-name); text-decoration: none; }
.go:hover { background: color-mix(in srgb, var(--signal) 86%, var(--bone)); }
</style>
