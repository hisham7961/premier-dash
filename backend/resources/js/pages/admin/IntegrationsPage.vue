<script setup>
/*
 * Outside services — V4-OPS.
 *
 * The owner asked to connect monitoring without editing a server file, which is the whole reason
 * this screen exists: *"Do not instruct ordinary users to edit server environment variables when a
 * secure administrative workflow is available."* A key typed here is encrypted at rest and never
 * read back, so this screen shows its last four characters and the day it was set, and nothing else.
 *
 * ## Three decisions, three switches, and they are deliberately not one
 *
 * Saving a key is not turning a provider on. Turning it on is not deciding what may leave this
 * platform with a fault. Collapsing them into one form is how a saved DSN starts sending customer
 * names the moment somebody presses Save — so each is its own request, and the screen says in
 * writing that saving sends nothing.
 *
 * ## Why every privacy switch is off and stays off until somebody says otherwise
 *
 * This platform holds customer names, invoice numbers, commercial figures and the hostname of a
 * production Odoo. An error report carries whatever was in scope when it was raised. So the default
 * is the fault and nothing around it, and each switch here is the owner's own decision to widen
 * that — which is why the dangerous ones carry what they would send rather than only their name.
 *
 * ## Verification sends a real event, and says so before it does
 *
 * The only way to prove a DSN works is to post to it. The event carries no fault message, no trace,
 * no route and no person, and the owner is told one was sent — a silent row appearing in somebody
 * else's monitoring would be a surprise in a system this screen does not own.
 */
import { computed, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiButton from '../../components/UiButton.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import StateBlock from '../../components/StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime } from '../../lib/format.js';

const { t, locale } = useI18n();

const { data, state, load, blocked } = useResource((signal) => admin.integrations(signal));

const providers = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/** Per-provider form state, held outside the payload so a reload does not wipe a half-typed key. */
const drafts = ref({});
const busy = ref(null);
const problem = ref(null);
const verified = ref({});

function draftOf(provider) {
    if (!drafts.value[provider.provider]) {
        drafts.value = {
            ...drafts.value,
            [provider.provider]: {
                public: { ...(provider.public_config ?? {}) },

                /*
                 * Empty, always, and never seeded from the payload: there is nothing to seed it
                 * from. A blank box that means "leave the stored key alone" is the only honest
                 * rendering of a key the server will not return.
                 */
                secret: '',
            },
        };
    }

    return drafts.value[provider.provider];
}

function setPublic(provider, key, value) {
    const draft = draftOf(provider);
    drafts.value = {
        ...drafts.value,
        [provider.provider]: { ...draft, public: { ...draft.public, [key]: value } },
    };
}

function setSecret(provider, value) {
    const draft = draftOf(provider);
    drafts.value = { ...drafts.value, [provider.provider]: { ...draft, secret: value } };
}

async function act(provider, key, run) {
    problem.value = null;
    busy.value = `${provider.provider}:${key}`;

    try {
        const response = await run();
        if (response?.data) data.value = response;
        return response;
    } catch (error) {
        problem.value = error?.payload?.problems?.[0] ?? 'request_failed';
        return null;
    } finally {
        busy.value = null;
    }
}

async function save(provider) {
    const draft = draftOf(provider);

    const payload = { public_config: draft.public };

    // An untouched box leaves the stored key alone. Sending '' would clear it, and a reader who
    // pressed Save after changing an unrelated field would have disconnected their monitoring.
    if (draft.secret.trim()) payload.secret = draft.secret.trim();

    const response = await act(provider, 'save', () => admin.updateIntegration(provider.provider, payload));

    if (response) setSecret(provider, '');
}

function toggleEnabled(provider, next) {
    return act(provider, 'enabled', () => admin.setIntegrationEnabled(provider.provider, { is_enabled: next }));
}

function togglePrivacy(provider, field, next) {
    return act(provider, `privacy:${field}`, () => admin.setIntegrationPrivacy(provider.provider, {
        privacy_policy: { ...(provider.privacy_policy ?? {}), [field]: next },
    }));
}

async function verify(provider) {
    const response = await act(provider, 'verify', () => admin.verifyIntegration(provider.provider));

    if (response) {
        verified.value = { ...verified.value, [provider.provider]: response.data ?? null };
        await load();
    }
}

/*
 * Three states reported separately, because collapsing them is how a key with a trailing space gets
 * a green tick. "Configured" says a key is stored. "On" says reports are being sent. "Checked" says
 * somebody proved the key works — and only the third is evidence.
 */
function readiness(provider) {
    if (!provider.is_configured) return { tone: 'neutral', label: t('admin.integrations.notConfigured') };
    if (!provider.is_enabled) return { tone: 'info', label: t('admin.integrations.configuredOff') };
    if (!provider.verified_at) return { tone: 'warning', label: t('admin.integrations.onUnverified') };
    return { tone: 'positive', label: t('admin.integrations.onVerified') };
}

/** The switches that widen what leaves this platform, as against the two that narrow it. */
const WIDENS = [
    'send_request_body',
    'send_query_string',
    'send_headers',
    'send_cookies',
    'send_user_identity',
    'send_sql',
];

const label = (row, key) => (locale.value === 'ar' ? row[`${key}_ar`] : row[key]);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.integrations.title')" :subtitle="t('admin.integrations.subtitle')" />

        <StateBlock v-if="blocked" :state="state" @retry="load" />

        <template v-else>
            <AlertBanner tone="warning" :body="locale === 'ar' ? meta?.note_ar : meta?.note" />

            <AlertBanner
                v-if="problem"
                tone="danger"
                :body="t(`admin.integrations.problems.${problem}`, {}, t('admin.integrations.problems.request_failed'))"
            />

            <UiCard v-for="provider in providers" :key="provider.provider">
                <template #header>
                    <div class="head">
                        <div>
                            <h2 class="head__name">{{ label(provider, 'label') }}</h2>
                            <p class="head__what">{{ label(provider, 'what_it_does') }}</p>
                        </div>
                        <StatusChip v-bind="readiness(provider)" />
                    </div>
                </template>

                <!-- What is stored, and never the key itself. -->
                <dl v-if="provider.secret_last_four" class="stored">
                    <div>
                        <dt>{{ t('admin.integrations.storedKey') }}</dt>
                        <dd>{{ t('admin.odoo.keyInstalled', { last4: provider.secret_last_four }) }}</dd>
                    </div>
                    <div v-if="provider.secret_set_at">
                        <dt>{{ t('admin.integrations.storedOn') }}</dt>
                        <dd>{{ formatDateTime(provider.secret_set_at, locale) }}</dd>
                    </div>
                </dl>

                <div class="fields">
                    <UiField
                        v-for="(spec, key) in provider.public_fields"
                        :key="key"
                        :label="label(spec, 'label')"
                        :hint="spec.required ? t('admin.integrations.required') : null"
                    >
                        <UiInput
                            :model-value="draftOf(provider).public[key] ?? ''"
                            @update:model-value="setPublic(provider, key, $event)"
                        />
                    </UiField>

                    <UiField
                        v-if="provider.secret_field"
                        :label="label(provider.secret_field, 'label')"
                        :hint="provider.secret_last_four
                            ? t('admin.integrations.secretReplaceHint')
                            : t('admin.integrations.secretHint')"
                    >
                        <UiInput
                            :model-value="draftOf(provider).secret"
                            type="password"
                            autocomplete="off"
                            :placeholder="provider.secret_last_four ? t('admin.integrations.unchanged') : ''"
                            @update:model-value="setSecret(provider, $event)"
                        />
                    </UiField>
                </div>

                <!--
                    What this platform may send with a fault. Off by default, each one the owner's
                    own decision, and the six that widen are grouped apart from the two that narrow
                    — so nobody turns off a scrubber while looking for a thing to turn on.
                -->
                <section v-if="provider.privacy_fields?.length" class="privacy">
                    <h3>{{ t('admin.integrations.privacyHeading') }}</h3>
                    <p class="privacy__why">{{ t('admin.integrations.privacyWhy') }}</p>

                    <div class="switches">
                        <div
                            v-for="field in provider.privacy_fields"
                            :key="field"
                            class="switch-row"
                            :class="{ 'switch-row--widens': WIDENS.includes(field) && provider.privacy_policy?.[field] }"
                        >
                            <UiSwitch
                                :model-value="Boolean(provider.privacy_policy?.[field])"
                                :label="t(`admin.integrations.privacy.${field}`)"
                                :disabled="busy === `${provider.provider}:privacy:${field}`"
                                @update:model-value="togglePrivacy(provider, field, $event)"
                            />
                            <p class="switch-row__what">{{ t(`admin.integrations.privacyWhat.${field}`) }}</p>
                        </div>
                    </div>
                </section>

                <!-- Why the last attempt failed, by cause: a refused key, a missing project, a
                     redirect and a rate limit have different fixes. -->
                <AlertBanner
                    v-if="provider.last_error_code"
                    tone="danger"
                    :title="t(`admin.integrations.errors.${provider.last_error_code}`, {}, provider.last_error_code)"
                    :body="provider.last_error_detail ?? ''"
                />

                <AlertBanner
                    v-if="verified[provider.provider]"
                    :tone="verified[provider.provider].ok ? 'positive' : 'warning'"
                    :body="locale === 'ar'
                        ? verified[provider.provider].detail_ar ?? ''
                        : verified[provider.provider].detail ?? ''"
                />

                <template #footer>
                    <div class="actions">
                        <UiButton
                            variant="primary"
                            :loading="busy === `${provider.provider}:save`"
                            @click="save(provider)"
                        >
                            {{ t('admin.integrations.save') }}
                        </UiButton>

                        <UiButton
                            :disabled="!provider.is_configured"
                            :loading="busy === `${provider.provider}:verify`"
                            @click="verify(provider)"
                        >
                            {{ t('admin.integrations.verify') }}
                        </UiButton>

                        <UiSwitch
                            :model-value="provider.is_enabled"
                            :label="t('admin.integrations.enabled')"
                            :disabled="!provider.is_configured || busy === `${provider.provider}:enabled`"
                            @update:model-value="toggleEnabled(provider, $event)"
                        />

                        <p class="actions__note">{{ t('admin.integrations.verifySends') }}</p>
                    </div>
                </template>
            </UiCard>
        </template>
    </PageBody>
</template>

<style scoped>
.head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--space-4);
}

.head__name {
    margin: 0;
    font-size: var(--type-2);
}

.head__what {
    margin: var(--space-1) 0 0;
    font-size: var(--type-1);
    color: var(--text-subtle);
    max-inline-size: 70ch;
}

.stored {
    display: flex;
    gap: var(--space-5);
    margin: 0 0 var(--space-4);
    padding: var(--space-3);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
}

.stored dt {
    font-size: var(--type-0);
    color: var(--text-subtle);
}

.stored dd {
    margin: var(--space-1) 0 0;
}

.fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: var(--space-3);
}

.privacy {
    margin-block-start: var(--space-4);
    padding-block-start: var(--space-4);
    border-block-start: 1px solid var(--border);
}

.privacy h3 {
    margin: 0;
    font-size: var(--type-1);
}

.privacy__why {
    margin: var(--space-1) 0 var(--space-3);
    font-size: var(--type-1);
    color: var(--text-subtle);
    max-inline-size: 70ch;
}

.switches {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: var(--space-3);
}

.switch-row {
    padding: var(--space-2) var(--space-3);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
}

/* A switch that is sending something out of this platform is marked, not merely on. */
.switch-row--widens {
    border-color: var(--warning-text);
}

.switch-row__what {
    margin: var(--space-1) 0 0;
    font-size: var(--type-0);
    color: var(--text-subtle);
}

.actions {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    flex-wrap: wrap;
}

.actions__note {
    margin: 0;
    font-size: var(--type-0);
    color: var(--text-subtle);
    flex-basis: 100%;
}

.mono {
    font-family: var(--font-mono);
    direction: ltr;
    unicode-bidi: isolate;
}
</style>
