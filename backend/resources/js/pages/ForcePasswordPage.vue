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
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import { auth as authApi } from '../api/endpoints.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { ApiError } from '../api/client.js';

const auth = useAuthStore();
const ui = useUiStore();
const router = useRouter();
const { t } = useI18n();

const current = ref('');
const next = ref('');
const confirmation = ref('');
const busy = ref(false);
const errors = ref({});

/*
 * The shortest password the server will take, from the signed-in account's own payload.
 *
 * `/auth/me` is one of the three endpoints this account can still reach while the flag is set,
 * which is what makes the policy available here at all. The fallback of 4 is the shipped
 * default and matters only in the moment before the account has been refreshed.
 */
const passwordMinimum = computed(() => Number(auth.user?.security?.password_policy?.min_length ?? 4));

async function submit() {
    busy.value = true;
    errors.value = {};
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
        } else {
            errors.value = { password: cause.message };
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <form class="pw" @submit.prevent="submit">
        <h1 class="t-h2 pw__title">{{ t('auth.mustChangeTitle') }}</h1>
        <p class="t-body-sm pw__hint">{{ t('auth.mustChangeHint') }}</p>

        <UiField :label="t('auth.currentPassword')" for-id="pw-current" :error="errors.current_password" required>
            <UiInput id="pw-current" v-model="current" type="password" autocomplete="current-password" />
        </UiField>

        <UiField
            :label="t('auth.newPassword')"
            for-id="pw-new"
            :error="errors.password"
            :hint="t('auth.passwordMin', { n: passwordMinimum })"
            required
        >
            <UiInput id="pw-new" v-model="next" type="password" autocomplete="new-password" />
        </UiField>

        <UiField :label="t('auth.confirmPassword')" for-id="pw-confirm" required>
            <UiInput id="pw-confirm" v-model="confirmation" type="password" autocomplete="new-password" />
        </UiField>

        <UiButton type="submit" variant="primary" block :loading="busy">{{ t('auth.changePassword') }}</UiButton>
    </form>
</template>

<style scoped>
.pw {
    width: 100%;
    max-width: 420px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-xl);
    box-shadow: var(--e2);
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}
.pw__title { margin: 0; }
.pw__hint { margin: 0; color: var(--text-muted); }
</style>
