<script setup>
/*
 * Shown when an administrator-set password is still in place. The API blocks every other
 * endpoint until this is done, so the UI blocks every other page too.
 *
 * ## It is no longer reached by every new account, and the page still earns its place
 *
 * Until note ٤ every account created from the Users screen arrived here, because the server
 * minted the password and nobody was meant to keep it. The owner now types the password and
 * hands it over, and a forced change is a switch on the create form that is off by default —
 * forcing it would take the account away from him the moment he gave it away, and with no
 * e-mail address there is no reset link back.
 *
 * So this page is kept rather than removed. Three things still arrive at it: an owner who
 * dictated a password over the telephone and ticked the switch; an administrator who set
 * somebody's password for them and ticked the same switch; and `restore()`, which reissues a
 * credential because the password a dormant account had must not be the password it comes back
 * with. The middleware behind it (`RequirePasswordChange`) is unchanged.
 *
 * The minimum length is read from the server rather than written here, because the policy is
 * a stored setting and a page that states its own number is a page that will one day state the
 * wrong one.
 */
import { computed, nextTick, ref } from 'vue';
import { useRouter } from 'vue-router';
import EntranceFrame from '../components/frame/EntranceFrame.vue';
import SecretInput from '../components/ui/SecretInput.vue';
import UiIcon from '../components/UiIcon.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import { auth as authApi } from '../api/endpoints.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { LOCALES, useI18n } from '../i18n/index.js';
import { ApiError } from '../api/client.js';

const auth = useAuthStore();
const ui = useUiStore();
const router = useRouter();
const { t, locale, setLocale } = useI18n();

const current = ref('');
const next = ref('');
const confirmation = ref('');
const busy = ref(false);
const errors = ref({});
/** What is wrong with none of the boxes: the server was not reached, or refused the whole of it. */
const wrong = ref(null);
/** One eye for the two that hold the same. */
const shown = ref(false);
const secretWords = computed(() => ({ show: t('auth.show'), hide: t('auth.hide'), caps: t('auth.caps'), arabic: t('auth.arabicKeys') }));

async function goTo(id) {
    await nextTick();
    document.getElementById(id)?.focus?.();
}

/** Whoever came to an account that is not theirs, or has not been given its password, is not held here. */
async function leave() {
    await auth.signOut();
    router.push('/login');
}

/*
 * The shortest password the server will take, from the signed-in account's own payload.
 *
 * `/auth/me` is one of the three endpoints this account can still reach while the flag is set,
 * which is what makes the policy available here at all. The fallback of 4 is the shipped
 * default and matters only in the moment before the account has been refreshed.
 */
const passwordMinimum = computed(() => Number(auth.user?.security?.password_policy?.min_length ?? 4));

async function submit() {
    errors.value = {};
    wrong.value = null;
    // Asked before anything is sent, and said at the box that is to be typed again.
    if (next.value !== confirmation.value) {
        errors.value = { password_confirmation: t('auth.notTheSame') };
        goTo('pw-confirm');
        return;
    }
    busy.value = true;
    try {
        await authApi.changePassword({
            current_password: current.value,
            password: next.value,
            password_confirmation: confirmation.value,
        });
        await auth.refresh();
        ui.toast(t('app.saved'), 'success');
        router.push('/');
    } catch (cause) {
        if (cause instanceof ApiError && cause.isValidation) {
            errors.value = Object.fromEntries(
                Object.entries(cause.errors ?? {}).map(([key, messages]) => [key, messages[0]]),
            );
            goTo(errors.value.current_password ? 'pw-current' : 'pw-new');
        } else {
            wrong.value = cause.message;
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
  <EntranceFrame :name="t('app.name')" :notice="t('auth.privateNotice')" :languages="LOCALES" :locale="locale" :label="t('app.language')" @choose="setLocale">
    <form class="asked" @submit.prevent="submit">
      <div class="asked__head">
        <h1 class="asked__title">{{ t('auth.mustChangeTitle') }}</h1>
        <p>{{ t('auth.mustChangeHint') }}</p>
        <p v-if="auth.user?.name" class="asked__who"><bdi>{{ auth.user.name }}</bdi><button type="button" class="asked__way" @click="leave">{{ t('app.signOut') }}</button></p>
      </div>

      <!-- For a password manager, which keeps a password under the name that stands beside it. -->
      <input class="sr-only" type="text" autocomplete="username" :value="auth.user?.email ?? auth.user?.username ?? auth.user?.name" readonly tabindex="-1" aria-hidden="true" />

      <UiField :label="t('auth.currentPassword')" for-id="pw-current" :error="errors.current_password" required>
        <SecretInput id="pw-current" v-model="current" autocomplete="current-password" :words="secretWords" :invalid="Boolean(errors.current_password)" />
      </UiField>

      <div class="new">
        <UiField :label="t('auth.newPassword')" for-id="pw-new" :error="errors.password" :hint="t('auth.passwordMin', { n: passwordMinimum })" required>
          <SecretInput id="pw-new" v-model="next" v-model:shown="shown" autocomplete="new-password" :words="secretWords" :invalid="Boolean(errors.password)" />
        </UiField>

        <UiField :label="t('auth.confirmPassword')" for-id="pw-confirm" :error="errors.password_confirmation" required>
          <SecretInput id="pw-confirm" v-model="confirmation" v-model:shown="shown" :eye="false" autocomplete="new-password" :words="secretWords" :invalid="Boolean(errors.password_confirmation)" />
        </UiField>
      </div>

      <p v-if="wrong" class="asked__said asked__said--wrong" role="alert"><UiIcon name="alert" :size="18" /><span>{{ wrong }}</span></p>

      <UiButton type="submit" variant="signal" size="lg" block :loading="busy">{{ t('auth.changePassword') }}</UiButton>
    </form>
  </EntranceFrame>
</template>

<style scoped>
/* The two that hold the same stand together, and apart from the one that ends here. */
.new { display: grid; gap: var(--space-4); margin-block-start: var(--space-2); }
</style>
