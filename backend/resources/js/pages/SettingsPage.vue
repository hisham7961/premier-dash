<script setup>
/*
 * My account: profile, password, second factor, what else opens it, and the devices signed in to it.
 */
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import FirstFew from '../components/FirstFew.vue';
import SecondFactor from '../components/access/SecondFactor.vue';
import ActDialog from '../components/legal/ActDialog.vue';
import PlainForm from '../components/legal/PlainForm.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiButton from '../components/UiButton.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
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
/** The one in use first, then the others from the latest used, and those never used at the end. */
const sessionRows = computed(() => [...(sessions.data.value?.data ?? [])].sort((a, b) => b.current - a.current || (b.last_used_at ?? '').localeCompare(a.last_used_at ?? '')));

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
                    <dd>{{ formatList(auth.companies.map((c) => asWritten(c.name)), locale) }}</dd>
                </div>
            </dl>
        </UiCard>

        <UiCard :title="t('auth.changePassword')">
            <PlainForm
                class="password"
                :action="t('auth.changePassword')"
                :fields="passwordFields"
                :send="authApi.changePassword"
                :about="changed"
                @done="passwordChanged"
            />
        </UiCard>

        <SecondFactor />

        <UiCard v-if="!auth.isFromOutside" :title="t('settings.federated.title')">
            <p class="t-body-sm federated__hint">{{ t('settings.federated.hint') }}</p>

            <p v-if="identities.error.value" class="t-body-sm federated__empty">{{ identities.error.value.message }}</p>
            <p v-else-if="identities.data.value && !identityRows.length" class="t-body-sm federated__empty">
                {{ t('settings.federated.none') }}
            </p>

            <ul v-else-if="identityRows.length" class="federated">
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
                    <UiButton size="sm" variant="danger" :aria-label="t('settings.federated.removeOf', { provider: row.label })" @click="askToRemove(row)">
                        {{ t('settings.federated.remove') }}
                    </UiButton>
                </li>
            </ul>
        </UiCard>

        <UiCard :title="t('settings.sessions')">
            <template #actions>
                <UiButton size="sm" variant="danger" @click="askToLeave">{{ t('settings.revokeAll') }}</UiButton>
            </template>

            <StateBlock v-if="sessions.blocked.value" :state="sessions.state.value" @retry="sessions.load" />
            <StateBlock v-else-if="!sessions.data.value" state="loading" :rows="3" />
            <FirstFew v-else v-slot="{ rows: shown }" :rows="sessionRows" :most="5"><ul class="sessions">
                <li v-for="session in shown" :key="session.id" class="sessions__item">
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
                    <UiButton size="sm" variant="ghost" :aria-label="t('settings.revokeOf', { device: session.name })" @click="askToEnd(session)">
                        {{ t('settings.revoke') }}
                    </UiButton>
                </li>
            </ul></FirstFew>
        </UiCard>

        <UiCard :title="t('settings.about')">
            <p class="t-body-sm about__body">{{ t('settings.aboutBody') }}</p>
            <!-- Served by this installation as a page of its own, so it opens whether or
                 not the bundle is working, and so an app-store reviewer can read it. -->
            <a class="about__link" href="/legal/privacy" target="_blank" rel="noopener">
                {{ t('settings.privacy') }}
            </a>
            <!-- Written by the build beside the files it is about. The day keeps a browser from showing the one of an older release. -->
            <a class="about__link" :href="`${built}licences.txt?${today}`" target="_blank" rel="noopener">
                {{ t('settings.licences') }}
            </a>
        </UiCard>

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
.about__body {
    color: var(--text-muted);
    margin: 0 0 var(--space-2);
}
.about__link {
    display: block;
    width: fit-content;
    min-height: 32px;
    color: var(--brand-ink);
    text-decoration-line: underline;
    text-underline-offset: 3px;
}
.facts {
    display: grid;
    gap: var(--space-3);
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    margin: 0;
}
.facts dt { font-size: var(--type-0); font-weight: 500; color: var(--text-muted); margin-bottom: var(--space-1); }
.facts dd { margin: 0; font-size: var(--type-2); overflow-wrap: anywhere; }
.password { max-width: 420px; }
.sessions { list-style: none; margin: 0; padding: 0; }
.sessions__item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-3);
    padding: var(--space-3) 0;
    border-bottom: 1px solid var(--border);
}
.sessions__item:last-child { border-bottom: 0; }
.sessions__name { margin: 0; font-weight: 500; font-size: var(--type-1); display: flex; align-items: center; gap: var(--space-2); }
.sessions__meta { margin: var(--space-1) 0 0; color: var(--text-muted); }

/* V4-OPS. The same rhythm as the session list: these two cards answer the same question —
   what can open this account — and a reader comparing them should not have to re-learn the
   shape. */
.federated { list-style: none; margin: 0; padding: 0; }
.federated__item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-3);
    padding: var(--space-3) 0;
    border-bottom: 1px solid var(--border);
}
.federated__item:last-child { border-bottom: 0; }
.federated__name { margin: 0; font-weight: 500; font-size: var(--type-1); }
.federated__meta { margin: var(--space-1) 0 0; color: var(--text-muted); }
.federated__hint { margin: 0 0 var(--space-2); color: var(--text-muted); }
.federated__empty { margin: 0; color: var(--text-subtle); }
</style>
