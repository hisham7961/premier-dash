<script setup>
/*
 * My account: what it takes to open it, who is signed in as me, and then what is changed once a year.
 *
 * What opens it leads, because it is the one thing on the page that decides how safe the rest is, with its own drawing. Whose it is
 * grips into it, and the two things it stands on beside that, the password and the devices, are under it. How it looks is chosen by
 * looking at it.
 */
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import FactList from '../components/legal/FactList.vue';
import SecondFactor from '../components/access/SecondFactor.vue';
import SignedInDevices from '../components/access/SignedInDevices.vue';
import WordsAndTheme from '../components/access/WordsAndTheme.vue';
import Gripping from '../components/layout/Gripping.vue';
import Tile from '../components/layout/Tile.vue';
import ActDialog from '../components/legal/ActDialog.vue';
import ActForm from '../components/legal/ActForm.vue';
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
    ...(auth.isFromOutside ? [] : [{ key: 'companies', label: t('filters.companies'), value: formatList(auth.companies.map((c) => asWritten(c.name)), locale.value), sentence: true }]),
    { key: 'timezone', label: t('settings.timezone'), value: auth.user?.preferences?.timezone },
    ...(auth.isFromOutside ? [] : [{ key: 'currency', label: t('settings.reportingCurrency'), value: auth.reportingCurrency }]),
]);

const role = computed(() => (locale.value === 'ar' ? auth.user?.role?.name_ar : auth.user?.role?.name));
/** What a person is known by where there is no picture of them. */
const mark = computed(() => [...(auth.user?.name ?? '').trim()][0] ?? '');
/** One bead for each sign-in, as far as they can be counted by eye; this one first. */
const BEADS = 160;
const beads = computed(() => (sessionRows.value.length > BEADS ? [] : sessionRows.value.map((one) => one.current).sort((a, b) => b - a)));

const passwordFields = computed(() => [
    { key: 'current_password', type: 'password', label: t('auth.currentPassword'), required: true, wide: true },
    { key: 'password', type: 'password', autocomplete: 'new-password', label: t('auth.newPassword'), required: true, wide: true },
    { key: 'password_confirmation', type: 'password', autocomplete: 'new-password', label: t('auth.confirmPassword'), required: true, wide: true },
]);
const changing = ref(false);

async function passwordChanged(answer) {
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

        <Gripping form="step" :rows="[250, 210]">
            <template #lead="{ grips }"><SecondFactor :grips="grips" /></template>
            <template #beside="{ grips }">
                <Tile hue="orchid" :title="t('settings.profile')" :grips="grips">
                    <div class="person">
                        <span class="person__mark" aria-hidden="true">{{ mark }}</span>
                        <p class="person__name"><span class="sr-only">{{ t('settings.name') }}</span><bdi>{{ auth.user?.name }}</bdi></p>
                        <p v-if="role" class="person__role"><span class="sr-only">{{ t('settings.role') }}</span>{{ role }}</p>
                    </div>
                    <FactList class="person__facts" :facts="profile" />
                </Tile>
            </template>
            <Tile :title="t('settings.sessions')" icon="display" tint="teal" :loading="!sessions.data.value && !sessions.blocked.value">
                <StateBlock v-if="sessions.blocked.value" depth="line" :state="sessions.state.value" />
                <template v-else>
                    <p class="held">{{ sessionRows.length }}</p>
                    <p class="beads" :class="{ 'beads--many': beads.length > 60 }" aria-hidden="true"><i v-for="(here, i) in beads" :key="i" :class="{ now: here }" /></p>
                </template>
            </Tile>
            <Tile hue="petrol" :title="t('auth.password')">
                <div class="word"><span class="word__dots" aria-hidden="true"><i v-for="n in 8" :key="n" /></span><UiButton @click="changing = true">{{ t('auth.changePassword') }}</UiButton></div>
            </Tile>
        </Gripping>

        <div class="rest">
            <Tile :title="t('settings.display')" :wide="7"><WordsAndTheme /></Tile>
            <div class="rest__side">
            <Tile v-if="!auth.isFromOutside" :title="t('settings.federated.title')" :wide="5">
                <p class="quiet">{{ t('settings.federated.hint') }}</p>
                <p v-if="identities.error.value" class="none">{{ identities.error.value.message }}</p>
                <p v-else-if="identities.data.value && !identityRows.length" class="none">{{ t('settings.federated.none') }}</p>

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
            </Tile>

            <StateBlock v-if="sessions.blocked.value" class="rest__all" depth="line" :state="sessions.state.value" @retry="sessions.load" />
            <Tile v-else :title="t('settings.sessions')" :wide="12">
                <template #acts><UiButton size="sm" variant="danger-quiet" @click="askToLeave">{{ t('settings.revokeAll') }}</UiButton></template>
                <StateBlock v-if="!sessions.data.value" state="loading" :rows="3" />
                <SignedInDevices v-else :sessions="sessionRows" @end="askToEnd" />
            </Tile>
            </div>
        </div>

        <footer class="about">
            <p class="quiet">{{ t('settings.aboutBody') }}</p>
            <!-- Served by this installation as a page of its own, so it opens whether or
                 not the bundle is working, and so an app-store reviewer can read it. -->
            <a href="/legal/privacy" target="_blank" rel="noopener">{{ t('settings.privacy') }}</a>
            <!-- Written by the build beside the files it is about. The day keeps a browser from showing the one of an older release. -->
            <a :href="`${built}licences.txt?${today}`" target="_blank" rel="noopener">{{ t('settings.licences') }}</a>
        </footer>

        <ActForm :open="changing" size="sm" :title="t('auth.changePassword')" :action="t('auth.changePassword')" :fields="passwordFields" :send="authApi.changePassword" @done="passwordChanged" @close="changing = false" />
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
.person { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: 0 var(--space-4); margin-block-end: var(--space-4); }
.person p { margin: 0; }
.person__mark { grid-row: span 2; display: grid; place-items: center; inline-size: 64px; block-size: 64px; border-radius: var(--corner-pill); background: var(--on); color: var(--off); font-size: var(--type-5); font-weight: var(--weight-lead); }
.person__name { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.person, .person__facts { margin-inline-start: var(--reach, 0px); }
.held { margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.beads { display: flex; flex-wrap: wrap; gap: var(--space-1); margin: var(--space-3) 0 0; }
.beads i { inline-size: 11px; block-size: 11px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.beads--many { gap: var(--space-1); }
.beads--many i { inline-size: 8px; block-size: 8px; }
.beads .now { background: var(--now); outline: 2px solid var(--now); outline-offset: 2px; }
.word { display: grid; align-content: space-between; justify-items: start; gap: var(--space-5); block-size: 100%; }
.word__dots { display: flex; gap: var(--space-2); padding-block: var(--space-3); }
.word__dots i { inline-size: 13px; block-size: 13px; border-radius: var(--corner-pill); background: var(--on); }
.rest { display: grid; gap: var(--space-2); }
@media (min-width: 1100px) { .rest { grid-template-columns: repeat(12, minmax(0, 1fr)); } .rest__side { grid-column: span 5; } }
.rest__side { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; }
.rest__side > :last-child { flex: 1; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.none { margin: var(--space-3) 0 0; font-size: var(--type-4); font-weight: var(--weight-name); }
.linked { display: grid; gap: var(--space-4); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.linked li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); }
.linked__what { display: grid; gap: var(--space-1); min-width: 0; overflow-wrap: anywhere; }
.linked__name { margin: 0; font-weight: var(--weight-name); }
.about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-5); padding: var(--space-3) var(--space-4); }
.about a { display: inline-flex; align-items: center; min-height: 32px; font-size: var(--type-1); color: var(--text); }
</style>
