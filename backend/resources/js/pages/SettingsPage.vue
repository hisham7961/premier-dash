<script setup>
/*
 * My account: profile, password, two-factor, and the devices holding a token.
 *
 * Recovery codes are shown once, here and nowhere else — the server stores them hashed and
 * cannot show them again, so the screen says so plainly rather than implying they can be
 * looked up later.
 */
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import UiModal from '../components/UiModal.vue';
import StatusChip from '../components/StatusChip.vue';
import AlertBanner from '../components/AlertBanner.vue';
import { auth as authApi } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { formatDateTime, formatList } from '../lib/format.js';
import { inLocale } from '../lib/bilingual.js';
import { ApiError } from '../api/client.js';

const auth = useAuthStore();
const ui = useUiStore();
const router = useRouter();
const { t, locale } = useI18n();

const sessions = useResource(() => authApi.sessions());
const sessionRows = computed(() => sessions.data.value?.data ?? []);

const passwordForm = ref({ current_password: '', password: '', password_confirmation: '' });
const passwordErrors = ref({});
const passwordBusy = ref(false);

const enrolment = ref(null); // { secret, otpauth_uri, qr_svg }
const confirmCode = ref('');
const recoveryCodes = ref(null);
const twoFactorErrors = ref({});
const twoFactorBusy = ref(false);
const disableOpen = ref(false);
const disablePassword = ref('');
// Turning the second factor off now takes the second factor, as the sign-in challenge and
// re-authentication already do. A recovery code is accepted here too — somebody who has lost
// the device has to be able to clear it with the codes they were given for that.
const disableCode = ref('');

async function changePassword() {
    passwordBusy.value = true;
    passwordErrors.value = {};
    try {
        const result = await authApi.changePassword(passwordForm.value);
        passwordForm.value = { current_password: '', password: '', password_confirmation: '' };
        ui.toast(inLocale(result, 'message', locale.value) || t('app.saved'), 'success');
        await sessions.load();
    } catch (cause) {
        passwordErrors.value = fieldErrors(cause);
    } finally {
        passwordBusy.value = false;
    }
}

function fieldErrors(cause) {
    if (cause instanceof ApiError && cause.isValidation) {
        return Object.fromEntries(Object.entries(cause.errors ?? {}).map(([key, messages]) => [key, messages[0]]));
    }
    return { _: cause.message };
}

async function beginTwoFactor() {
    twoFactorBusy.value = true;
    twoFactorErrors.value = {};
    try {
        enrolment.value = await authApi.twoFactorBegin({});
    } catch (cause) {
        twoFactorErrors.value = fieldErrors(cause);
    } finally {
        twoFactorBusy.value = false;
    }
}

async function confirmTwoFactor() {
    twoFactorBusy.value = true;
    twoFactorErrors.value = {};
    try {
        const result = await authApi.twoFactorConfirm({ code: confirmCode.value });
        recoveryCodes.value = result.recovery_codes;
        enrolment.value = null;
        confirmCode.value = '';
        await auth.refresh();
    } catch (cause) {
        twoFactorErrors.value = fieldErrors(cause);
    } finally {
        twoFactorBusy.value = false;
    }
}

async function regenerate() {
    try {
        const result = await authApi.recoveryCodes({});
        recoveryCodes.value = result.recovery_codes;
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

async function disableTwoFactor() {
    twoFactorBusy.value = true;
    try {
        await authApi.twoFactorDisable({
            current_password: disablePassword.value,
            code: disableCode.value,
        });
        disableOpen.value = false;
        disablePassword.value = '';
        disableCode.value = '';
        await auth.refresh();
        ui.toast(t('app.saved'), 'success');
    } catch (cause) {
        twoFactorErrors.value = fieldErrors(cause);
    } finally {
        twoFactorBusy.value = false;
    }
}

async function revoke(session) {
    try {
        await authApi.revokeSession(session.id);
        if (session.current) {
            auth.forceSignOut();
            router.push('/login');
            return;
        }
        await sessions.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

async function revokeAll() {
    if (!window.confirm(t('settings.revokeAll'))) return;
    await authApi.logoutAll();
    auth.forceSignOut();
    router.push('/login');
}

/*
 * V4-OPS. The Google and Apple accounts that can open this one.
 *
 * Read-only here, with one destructive action. There is deliberately no "link" button: linking
 * needs an ID token, which means completing the provider's own sign-in flow in a browser, and
 * the server refuses the link without the password typed again. A button that opened a provider
 * popup and then met a 403 would be a worse experience than not offering it, so until the
 * provider flow is wired into the sign-in page this screen shows what is linked and lets it be
 * removed.
 *
 * Removal is offered without reauthentication because it can only NARROW access — making it
 * harder than linking is how a compromised link stays live while somebody hunts for a password.
 */
const identities = useResource(() => authApi.federatedIdentities(), { initial: [] });

const identityRows = computed(() => (identities.data.value ?? []).map((row) => ({
    ...row,
    label: t(`settings.federated.${row.provider}`, {}, row.provider),
})));

async function unlink(provider) {
    if (!window.confirm(t('settings.federated.confirmRemove'))) return;

    try {
        await authApi.federatedUnlink(provider);
        ui.toast(t('settings.federated.removed'), 'success');
        await identities.load();
    } catch (cause) {
        ui.toast(cause instanceof ApiError ? cause.message : t('settings.federated.removeFailed'), 'danger');
    }
}

onMounted(sessions.load);
// Signing in through another provider is for those who work here, and nobody else is answered about it.
if (!auth.isFromOutside) onMounted(identities.load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('settings.title')" />

        <UiCard :title="t('settings.profile')">
            <dl class="facts">
                <div><dt>{{ t('settings.name') }}</dt><dd>{{ auth.user?.name }}</dd></div>
                <div><dt>{{ t('settings.email') }}</dt><dd>{{ auth.user?.email }}</dd></div>
                <div>
                    <dt>{{ t('settings.role') }}</dt>
                    <dd>{{ locale === 'ar' ? auth.user?.role?.name_ar : auth.user?.role?.name }}</dd>
                </div>
                <div><dt>{{ t('settings.timezone') }}</dt><dd>{{ auth.user?.preferences?.timezone }}</dd></div>
                <div v-if="!auth.isFromOutside"><dt>{{ t('settings.reportingCurrency') }}</dt><dd>{{ auth.reportingCurrency }}</dd></div>
                <div v-if="!auth.isFromOutside">
                    <dt>{{ t('filters.companies') }}</dt>
                    <dd dir="auto">{{ formatList(auth.companies.map((c) => c.name), locale) }}</dd>
                </div>
            </dl>
        </UiCard>

        <UiCard :title="t('auth.changePassword')">
            <form class="form" @submit.prevent="changePassword">
                <UiField :label="t('auth.currentPassword')" :error="passwordErrors.current_password" required>
                    <UiInput v-model="passwordForm.current_password" type="password" autocomplete="current-password" />
                </UiField>
                <UiField :label="t('auth.newPassword')" :error="passwordErrors.password" required>
                    <UiInput v-model="passwordForm.password" type="password" autocomplete="new-password" />
                </UiField>
                <UiField :label="t('auth.confirmPassword')" required>
                    <UiInput v-model="passwordForm.password_confirmation" type="password" autocomplete="new-password" />
                </UiField>
                <div class="form__submit">
                    <UiButton type="submit" variant="primary" :loading="passwordBusy">{{ t('auth.changePassword') }}</UiButton>
                </div>
            </form>
        </UiCard>

        <UiCard :title="t('settings.twoFactor')">
            <template #actions>
                <StatusChip
                    :tone="auth.twoFactorEnabled ? 'positive' : 'warning'"
                    :label="auth.twoFactorEnabled ? t('settings.twoFactorOn') : t('settings.twoFactorOff')"
                />
            </template>

            <div v-if="recoveryCodes" class="recovery">
                <AlertBanner tone="warning" icon="!" :title="t('settings.recoveryCodes')" :body="t('settings.recoveryCodesHint')" />
                <ul class="recovery__list mono">
                    <li v-for="code in recoveryCodes" :key="code">{{ code }}</li>
                </ul>
                <UiButton size="sm" @click="recoveryCodes = null">{{ t('app.close') }}</UiButton>
            </div>

            <div v-else-if="enrolment" class="enrol">
                <p class="t-body-sm">{{ t('settings.scanQr') }}</p>
                <!-- The QR is an SVG the server rendered from the enrolment URI; it carries no
                     script and is inserted as markup so it scales cleanly. -->
                <div class="enrol__qr" v-html="enrolment.qr_svg" />
                <p class="mono enrol__secret">{{ enrolment.secret }}</p>
                <UiField :label="t('auth.code')" :error="twoFactorErrors.code" required>
                    <UiInput v-model="confirmCode" inputmode="numeric" numeric />
                </UiField>
                <UiButton variant="primary" :loading="twoFactorBusy" @click="confirmTwoFactor">{{ t('auth.verify') }}</UiButton>
            </div>

            <div v-else class="twofa">
                <UiButton v-if="!auth.twoFactorEnabled" variant="primary" :loading="twoFactorBusy" @click="beginTwoFactor">
                    {{ t('settings.enableTwoFactor') }}
                </UiButton>
                <template v-else>
                    <UiButton @click="regenerate">{{ t('settings.regenerate') }}</UiButton>
                    <UiButton variant="danger" @click="disableOpen = true">{{ t('settings.disableTwoFactor') }}</UiButton>
                </template>
                <p v-if="twoFactorErrors._" class="t-body-sm error">{{ twoFactorErrors._ }}</p>
            </div>
        </UiCard>

        <UiCard v-if="!auth.isFromOutside" :title="t('settings.federated.title')">
            <p class="t-body-sm federated__hint">{{ t('settings.federated.hint') }}</p>

            <p v-if="!identityRows.length" class="t-body-sm federated__empty">
                {{ t('settings.federated.none') }}
            </p>

            <ul v-else class="federated">
                <li v-for="row in identityRows" :key="row.provider" class="federated__item">
                    <div>
                        <p class="federated__name">{{ row.label }}</p>
                        <!-- The address the provider gave when the link was made, not a current
                             one, and never the provider's subject: the subject identifies this
                             person across every app that uses the same provider. -->
                        <p class="t-body-sm federated__meta">
                            <bdi v-if="row.email_at_link">{{ row.email_at_link }}</bdi>
                            <span v-else>{{ t('settings.federated.noAddress') }}</span>
                        </p>
                        <p class="t-body-sm federated__meta datetime facts-line">
                            <span>{{ t('settings.federated.linkedAt') }}: {{ formatDateTime(row.linked_at, locale) }}</span>
                            <span v-if="row.last_used_at">{{ t('settings.lastUsed') }}: {{ formatDateTime(row.last_used_at, locale) }}</span>
                        </p>
                    </div>
                    <UiButton size="sm" variant="danger" @click="unlink(row.provider)">
                        {{ t('settings.federated.remove') }}
                    </UiButton>
                </li>
            </ul>
        </UiCard>

        <UiCard :title="t('settings.sessions')">
            <template #actions>
                <UiButton size="sm" variant="danger" @click="revokeAll">{{ t('settings.revokeAll') }}</UiButton>
            </template>

            <ul class="sessions">
                <li v-for="session in sessionRows" :key="session.id" class="sessions__item">
                    <div>
                        <p class="sessions__name">
                            <bdi>{{ session.name }}</bdi>
                            <StatusChip v-if="session.current" tone="brand" :label="t('settings.current')" />
                        </p>
                        <!-- `.datetime`, not `.num`: a formatted date is not a figure, and
                             forcing it left to right throws the Arabic month name and the
                             comma to the wrong ends. -->
                        <p class="t-body-sm sessions__meta datetime facts-line">
                            <span>{{ t('settings.created') }}: {{ formatDateTime(session.created_at, locale) }}</span>
                            <span v-if="session.last_used_at">{{ t('settings.lastUsed') }}: {{ formatDateTime(session.last_used_at, locale) }}</span>
                        </p>
                    </div>
                    <UiButton size="sm" variant="ghost" @click="revoke(session)">{{ t('settings.revoke') }}</UiButton>
                </li>
            </ul>
        </UiCard>

        <UiCard :title="t('settings.about')">
            <p class="t-body-sm about__body">{{ t('settings.aboutBody') }}</p>
            <!-- Served by this installation as a page of its own, so it opens whether or
                 not the bundle is working, and so an app-store reviewer can read it. -->
            <a class="about__link" href="/legal/privacy" target="_blank" rel="noopener">
                {{ t('settings.privacy') }}
            </a>
        </UiCard>

        <UiModal :open="disableOpen" :title="t('settings.disableTwoFactor')" size="sm" @close="disableOpen = false">
            <UiField :label="t('auth.currentPassword')" :error="twoFactorErrors.current_password" required>
                <UiInput v-model="disablePassword" type="password" autocomplete="current-password" />
            </UiField>
            <UiField :label="t('auth.code')" :error="twoFactorErrors.code" required>
                <UiInput v-model="disableCode" inputmode="numeric" autocomplete="one-time-code" />
            </UiField>
            <template #footer>
                <UiButton variant="ghost" @click="disableOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="danger" :loading="twoFactorBusy" @click="disableTwoFactor">{{ t('app.confirm') }}</UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.about__body {
    color: var(--text-muted);
    margin: 0 0 10px;
}
.about__link {
    color: var(--brand-ink);
    text-underline-offset: 3px;
}
.facts {
    display: grid;
    gap: 14px;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    margin: 0;
}
.facts dt { font-size: 12.5px; font-weight: 600; color: var(--text-muted); margin-bottom: 3px; }
.facts dd { margin: 0; font-size: 15px; }
.form { display: flex; flex-direction: column; gap: 14px; max-width: 420px; }
.form__submit { display: flex; }
.twofa { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
.enrol { display: flex; flex-direction: column; gap: 12px; max-width: 320px; }
.enrol__qr { width: 180px; height: 180px; background: #fff; padding: 8px; border-radius: var(--radius-md); }
.enrol__qr :deep(svg) { width: 100%; height: 100%; }
.enrol__secret { color: var(--text-muted); word-break: break-all; }
.recovery { display: flex; flex-direction: column; gap: 12px; align-items: flex-start; }
.recovery__list {
    list-style: none;
    margin: 0;
    padding: 12px 16px;
    background: var(--surface-sunken);
    border-radius: var(--radius-md);
    columns: 2;
    gap: 16px;
}
.sessions { list-style: none; margin: 0; padding: 0; }
.sessions__item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid var(--border);
}
.sessions__item:last-child { border-bottom: 0; }
.sessions__name { margin: 0; font-weight: 600; font-size: 14px; display: flex; align-items: center; gap: 8px; }
.sessions__meta { margin: 2px 0 0; color: var(--text-muted); }

/* V4-OPS. The same rhythm as the session list: these two cards answer the same question —
   what can open this account — and a reader comparing them should not have to re-learn the
   shape. */
.federated { list-style: none; margin: 0; padding: 0; }
.federated__item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid var(--border);
}
.federated__item:last-child { border-bottom: 0; }
.federated__name { margin: 0; font-weight: 600; font-size: 14px; }
.federated__meta { margin: 2px 0 0; color: var(--text-muted); }
.federated__hint { margin: 0 0 10px; color: var(--text-muted); }
.federated__empty { margin: 0; color: var(--text-subtle); }
.error { color: var(--danger-text); margin: 0; }
</style>
