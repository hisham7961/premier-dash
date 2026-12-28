<script setup>
/*
 * My account: what it takes to open it, who is signed in as me, and then what is changed once a year.
 *
 * What opens it leads, because it is the one thing on the page that decides how safe the rest is. The devices follow
 * with their count. The password, the linked accounts, the language and the papers are parts of one sheet.
 */
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import FactList from '../components/legal/FactList.vue';
import SecondFactor from '../components/access/SecondFactor.vue';
import SignedInDevices from '../components/access/SignedInDevices.vue';
import WordsAndTheme from '../components/access/WordsAndTheme.vue';
import Register from '../components/layout/Register.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import Tile from '../components/layout/Tile.vue';
import ActDialog from '../components/legal/ActDialog.vue';
import PlainForm from '../components/legal/PlainForm.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiButton from '../components/UiButton.vue';
import StateBlock from '../components/StateBlock.vue';
import { auth as authApi } from '../api/endpoints.js';
import { useAct } from '../composables/useAct.js';
import { useResource } from '../composables/useResource.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { formatDateTime, formatList } from '../lib/format.js';
import { asWritten, inLocale } from '../lib/bilingual.js';

const auth = useAuthStore();
const ui = useUiStore();
const router = useRouter();
const { t, locale } = useI18n();
/** Where the build puts its files, and the day. */
const [built, today] = [import.meta.env?.BASE_URL ?? '/build/', new Date().toISOString().slice(0, 10)];

const sessions = useResource(() => authApi.sessions());
const sessionRows = computed(() => sessions.data.value?.data ?? []);

/** Who the account belongs to, as somebody else would describe it. */
const profile = computed(() => [
    { key: 'email', label: t('settings.email'), value: auth.user?.email },
    { key: 'role', label: t('settings.role'), value: locale.value === 'ar' ? auth.user?.role?.name_ar : auth.user?.role?.name },
    ...(auth.isFromOutside ? [] : [{ key: 'companies', label: t('filters.companies'), value: formatList(auth.companies.map((c) => asWritten(c.name)), locale.value), sentence: true }]),
    { key: 'timezone', label: t('settings.timezone'), value: auth.user?.preferences?.timezone },
    ...(auth.isFromOutside ? [] : [{ key: 'currency', label: t('settings.reportingCurrency'), value: auth.reportingCurrency }]),
]);

const passwordFields = computed(() => [
    { key: 'current_password', type: 'password', label: t('auth.currentPassword'), required: true, wide: true },
    { key: 'password', type: 'password', autocomplete: 'new-password', label: t('auth.newPassword'), required: true, wide: true },
    { key: 'password_confirmation', type: 'password', autocomplete: 'new-password', label: t('auth.confirmPassword'), required: true, wide: true },
]);
/** How often it was changed from here, which is what empties the boxes again. */
const changed = ref(0);

async function passwordChanged(answer) {
    changed.value += 1;
    ui.toast(inLocale(answer, 'message', locale.value) || t('app.saved'), 'success');
    await sessions.load();
}

/* What is asked about twice: signing a device out, or all of them, and taking a linked account off. */
const { busy, refusals, run, forget } = useAct();
const ending = ref(null);
const leaving = ref(false);
const removing = ref(null);

function askToEnd(session) {
    forget();
    ending.value = session;
}

async function end() {
    if (!await run(() => authApi.revokeSession(ending.value.id))) return;
    const here = ending.value.current;
    ending.value = null;
    if (!here) return sessions.load();
    auth.forceSignOut();
    router.push('/login');
}

function askToLeave() {
    forget();
    leaving.value = true;
}

function askToRemove(row) {
    forget();
    removing.value = row;
}

async function revokeAll() {
    if (!await run(() => authApi.logoutAll())) return;
    leaving.value = false;
    auth.forceSignOut();
    router.push('/login');
}

/*
 * The Google and Apple accounts that can open this one. They are shown and can be taken off, and are
 * linked where somebody signs in, because linking needs what only the provider's own page gives.
 *
 * Taking one off asks for no password: it can only narrow who gets in.
 */
const identities = useResource(() => authApi.federatedIdentities());
const identityRows = computed(() => (identities.data.value?.data ?? []).map((row) => ({
    ...row,
    label: t(`settings.federated.${row.provider}`, {}, row.provider),
})));

async function unlink() {
    if (!await run(() => authApi.federatedUnlink(removing.value.provider))) return;
    removing.value = null;
    ui.toast(t('settings.federated.removed'), 'success');
    await identities.load();
}

onMounted(sessions.load);
// Signing in through another provider is for those who work here, and nobody else is answered about it.
if (!auth.isFromOutside) onMounted(identities.load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('settings.title')" />

        <div class="mine">
            <SecondFactor />
            <Tile :title="t('settings.profile')" :wide="4">
                <p class="mine__name"><span class="sr-only">{{ t('settings.name') }}</span><bdi>{{ auth.user?.name }}</bdi></p>
                <FactList :facts="profile" />
            </Tile>
        </div>

        <StateBlock v-if="sessions.blocked.value" :state="sessions.state.value" @retry="sessions.load" />
        <Register v-else :label="t('settings.sessions')" :noun="t('settings.sessions')" :held="sessions.data.value ? sessionRows.length : null">
            <template #acts><UiButton variant="danger-quiet" @click="askToLeave">{{ t('settings.revokeAll') }}</UiButton></template>
            <StateBlock v-if="!sessions.data.value" state="loading" :rows="3" />
            <SignedInDevices v-else :sessions="sessionRows" @end="askToEnd" />
        </Register>

        <Sheet>
            <SheetPart beside :level="2" :title="t('auth.password')">
                <details class="fold">
                    <summary>{{ t('auth.changePassword') }}</summary>
                    <PlainForm
                        class="fold__form"
                        :action="t('auth.changePassword')"
                        :fields="passwordFields"
                        :send="authApi.changePassword"
                        :about="changed"
                        @done="passwordChanged"
                    />
                </details>
            </SheetPart>

            <SheetPart v-if="!auth.isFromOutside" beside :level="2" :title="t('settings.federated.title')" :note="t('settings.federated.hint')">
                <p v-if="identities.error.value" class="quiet">{{ identities.error.value.message }}</p>
                <p v-else-if="identities.data.value && !identityRows.length" class="quiet">{{ t('settings.federated.none') }}</p>

                <ul v-else-if="identityRows.length" class="linked">
                    <li v-for="row in identityRows" :key="row.provider">
                        <div class="linked__what">
                            <p class="linked__name">{{ row.label }}</p>
                            <!-- The address the provider gave when the link was made, not a current
                                 one, and never the provider's subject: the subject identifies this
                                 person across every app that uses the same provider. -->
                            <p class="quiet"><bdi v-if="row.email_at_link">{{ row.email_at_link }}</bdi><span v-else>{{ t('settings.federated.noAddress') }}</span></p>
                            <p class="quiet datetime facts-line">
                                <span>{{ t('settings.federated.linkedAt') }}: {{ formatDateTime(row.linked_at, locale) }}</span>
                                <span v-if="row.last_used_at">{{ t('settings.lastUsed') }}: {{ formatDateTime(row.last_used_at, locale) }}</span>
                            </p>
                        </div>
                        <UiButton size="sm" variant="danger-quiet" :aria-label="t('settings.federated.removeOf', { provider: row.label })" @click="askToRemove(row)">
                            {{ t('settings.federated.remove') }}
                        </UiButton>
                    </li>
                </ul>
            </SheetPart>

            <SheetPart beside :level="2" :title="t('settings.display')"><WordsAndTheme /></SheetPart>

            <SheetPart beside :level="2" :title="t('settings.about')">
                <p class="quiet">{{ t('settings.aboutBody') }}</p>
                <p class="about">
                    <!-- Served by this installation as a page of its own, so it opens whether or
                         not the bundle is working, and so an app-store reviewer can read it. -->
                    <a href="/legal/privacy" target="_blank" rel="noopener">{{ t('settings.privacy') }}</a>
                    <!-- Written by the build beside the files it is about. The day keeps a browser from showing the one of an older release. -->
                    <a :href="`${built}licences.txt?${today}`" target="_blank" rel="noopener">{{ t('settings.licences') }}</a>
                </p>
            </SheetPart>
        </Sheet>

        <ActDialog
            :open="removing !== null"
            size="sm"
            danger
            :title="t('settings.federated.removeOf', { provider: removing?.label ?? '' })"
            :body="t('settings.federated.confirmRemove')"
            :action="t('settings.federated.remove')"
            :busy="busy"
            :refusals="refusals"
            @close="removing = null"
            @done="unlink"
        />
        <ActDialog
            :open="ending !== null"
            size="sm"
            danger
            :title="t('settings.revokeOf', { device: ending?.name ?? '' })"
            :body="t(ending?.current ? 'settings.revokeHereBody' : 'settings.revokeBody')"
            :action="t('settings.revoke')"
            :busy="busy"
            :refusals="refusals"
            @close="ending = null"
            @done="end"
        />
        <ActDialog
            :open="leaving"
            size="sm"
            danger
            :title="t('settings.revokeAll')"
            :body="t('settings.revokeAllBody')"
            :action="t('settings.revokeAll')"
            :busy="busy"
            :refusals="refusals"
            @close="leaving = false"
            @done="revokeAll"
        />
    </PageBody>
</template>

<style scoped>
.mine { display: grid; gap: var(--space-2); }
@media (min-width: 1100px) { .mine { grid-template-columns: repeat(12, minmax(0, 1fr)); } }
.mine__name { margin: 0 0 var(--space-4); font-size: var(--type-4); line-height: var(--leading-head); font-weight: 400; overflow-wrap: anywhere; }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.fold summary { width: fit-content; min-height: 32px; font-weight: 500; }
.fold__form { max-width: 26rem; margin-block-start: var(--space-3); }
.linked { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.linked li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); }
.linked__what { display: grid; gap: var(--space-1); min-width: 0; overflow-wrap: anywhere; }
.linked__name { margin: 0; font-weight: 500; }
.about { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; }
.about a { display: inline-flex; align-items: center; min-height: 32px; font-size: var(--type-1); color: var(--text); }
</style>
