<script setup>
/*
 * The AI Control Center.
 *
 * The design problem here is honesty about state. "AI: on" would be a lie five different ways,
 * so the top of the page is a row of the five facts that have to be true before a question can
 * be answered — configured, switched on, connection checked, a model has answered, a provider
 * is approved for something — and each one that is false appears again, as a sentence, in the
 * list of what is in the way. A reader should be able to tell from the top of the screen which
 * single thing to do next.
 *
 * Three things this page is careful about:
 *
 *  1. The key is write-only. It is posted once and only its last four characters ever come
 *     back. There is no "show key".
 *  2. The one button that spends money says so, names the provider, and asks for the model's
 *     own gateway name typed back before it will do anything.
 *  3. Nothing here is presented as more certain than it is. An unknown price reads "not
 *     recorded" rather than zero; an unknown capability reads "unknown" rather than no; a
 *     listed model reads "listed" rather than "available".
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import UiButton from '../../components/UiButton.vue';
import UiModal from '../../components/UiModal.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import ConversationsKept from '../../components/ConversationsKept.vue';
import StateBlock from '../../components/StateBlock.vue';
import ProgressBar from '../../components/ProgressBar.vue';
import { ai } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate } from '../../lib/format.js';
import { ApiError } from '../../api/client.js';

const ui = useUiStore();
const { t, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => ai.status());

const picture = computed(() => data.value?.data ?? null);
const gateway = computed(() => picture.value?.gateway ?? null);
const privacy = computed(() => picture.value?.privacy ?? null);
const providers = computed(() => picture.value?.providers ?? []);
const models = computed(() => picture.value?.models ?? []);
const profiles = computed(() => picture.value?.profiles ?? []);
const budgets = computed(() => picture.value?.budgets ?? []);
const blockers = computed(() => picture.value?.blockers ?? []);

const form = ref({ url: '', key: '', enabled: false, timeout_connect: 3, timeout_read: 60 });
const errors = ref({});
const busy = ref(false);
const probing = ref(false);

const verifying = ref(null);
const confirmName = ref('');
const verifyBusy = ref(false);

const discoverFor = ref('');

/* Each of the five facts, as a chip. A false one is not hidden — it is the answer. */
const facts = computed(() => {
    const g = gateway.value;
    if (!g) return [];
    return [
        { on: g.configured, yes: t('ai.gateway.configured'), no: t('ai.gateway.notConfigured') },
        { on: g.enabled, yes: t('ai.gateway.enabled'), no: t('ai.gateway.disabled') },
        { on: g.connection_checked, yes: t('ai.gateway.checked'), no: t('ai.gateway.notChecked') },
        { on: g.generation_verified, yes: t('ai.gateway.generated'), no: t('ai.gateway.notGenerated') },
    ];
});

const providerOptions = computed(() => providers.value.map((p) => ({ value: p.key, label: p.name })));

function syncForm() {
    const g = gateway.value;
    if (!g) return;
    form.value = {
        url: g.address ?? '',
        key: '',
        enabled: Boolean(g.enabled),
        timeout_connect: form.value.timeout_connect,
        timeout_read: form.value.timeout_read,
    };
}

function errorsFrom(cause) {
    if (cause instanceof ApiError && cause.errors) {
        return Object.fromEntries(Object.entries(cause.errors).map(([k, messages]) => [k, messages[0]]));
    }
    return { _: cause.message };
}

async function saveGateway() {
    busy.value = true;
    errors.value = {};
    try {
        const payload = {
            url: form.value.url,
            enabled: form.value.enabled,
            timeout_connect: Number(form.value.timeout_connect),
            timeout_read: Number(form.value.timeout_read),
        };
        // An untouched key field means "leave the saved one alone", not "clear it".
        if (form.value.key !== '') payload.key = form.value.key;

        await ai.saveGateway(payload);
        form.value.key = '';
        ui.toast(t('app.saved'), 'success');
        await load();
        syncForm();
    } catch (cause) {
        errors.value = errorsFrom(cause);
    } finally {
        busy.value = false;
    }
}

async function probe() {
    probing.value = true;
    try {
        const result = await ai.probeGateway();
        ui.toast(result.data?.gateway_version
            ? `${t('ai.gateway.probeOk')} ${result.data.gateway_version}`
            : t('ai.gateway.probeOk'), 'success');
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        probing.value = false;
        await load();
    }
}

async function discover() {
    if (!discoverFor.value) return;
    busy.value = true;
    try {
        const result = await ai.discoverModels({ provider: discoverFor.value });
        ui.toast(t('ai.models.discovered', {
            listed: result.data.listed.length,
            added: result.data.added.length,
        }), 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

async function savePrivacy(mode) {
    busy.value = true;
    try {
        await ai.savePrivacy({ mode });
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

/*
 * One editor, four shapes.
 *
 * Each of these is a short form over an endpoint that already validates everything it is
 * given, so the screen's job is to put the right fields in front of the owner and to send
 * exactly what they typed — not to re-implement the rules. A blank numeric field is sent as
 * null rather than zero, because the difference between "free" and "nobody has established
 * the price" is the difference between a budget that works and one that does not.
 */
const KINDS = ['openai', 'anthropic', 'gemini', 'deepseek', 'openai_compatible', 'ollama', 'mock'];
const LEVELS = ['none', 'public', 'internal', 'confidential', 'restricted'];

const editing = ref(null);
const draft = ref({});
const draftErrors = ref({});
const draftBusy = ref(false);

const kindOptions = computed(() => KINDS.map((value) => ({ value, label: value })));
const levelOptions = computed(() => LEVELS.map((value) => ({ value, label: classification(value) })));
const purposeOptions = computed(() => ['chat', 'report', 'insight', 'classify', 'summarise']
    .map((value) => ({ value, label: t(`ai.purpose.${value}`, {}, value) })));
const modelOptions = computed(() => models.value
    .map((model) => ({ value: String(model.id), label: model.provider ? `${model.gateway_name} (${model.provider})` : model.gateway_name })));

function blank(value) {
    return value === '' || value === null || value === undefined ? null : Number(value);
}

/** What is on record stands in the field: one left empty is sent as a price nobody knows. */
function recorded(price) {
    return price === null || price === undefined ? '' : String(Number(price));
}

function editProvider(provider) {
    editing.value = { kind: 'provider', id: provider?.id ?? null };
    draftErrors.value = {};
    draft.value = provider
        ? {
            name: provider.name_en,
            name_ar: provider.name_ar,
            kind: provider.kind,
            is_local: provider.local,
            max_classification: provider.approved_for,
            is_enabled: provider.enabled,
        }
        : { key: '', name: '', name_ar: '', kind: 'openai', is_local: false, max_classification: 'none', is_enabled: false };
}

function editModel(model) {
    editing.value = { kind: 'model', id: model.id };
    draftErrors.value = {};
    draft.value = {
        name: model.name_en,
        name_ar: model.name_ar,
        context_window: model.context_window,
        supports_tools: model.supports_tools,
        supports_transcription: model.supports_transcription,
        supports_web_search: model.supports_web_search,
        cost_input_per_million: recorded(model.cost_input_per_million),
        cost_output_per_million: recorded(model.cost_output_per_million),
        cost_per_web_search: recorded(model.cost_per_web_search),
        is_enabled: model.enabled,
    };
}

function editProfile(profile) {
    editing.value = { kind: 'profile', id: profile?.id ?? null };
    draftErrors.value = {};
    draft.value = profile
        ? {
            name: profile.name_en,
            name_ar: profile.name_ar,
            purpose: profile.purpose,
            max_classification: profile.carries_up_to,
            is_enabled: profile.enabled,
            models: [],
        }
        : { key: '', name: '', name_ar: '', purpose: 'chat', max_classification: 'internal', is_enabled: false, models: [] };
}

function editBudget(budget) {
    editing.value = { kind: 'budget', id: null };
    draftErrors.value = {};
    draft.value = budget
        ? { scope: budget.scope, period: budget.period, limit_usd: budget.limit, warn_at_fraction: '0.8', is_enabled: true }
        : { scope: 'global', period: 'monthly', limit_usd: '', warn_at_fraction: '0.8', is_enabled: true };
}

const editorTitle = computed(() => {
    if (!editing.value) return '';
    return {
        provider: t('ai.providers.title'),
        model: t('ai.models.title'),
        profile: t('ai.profiles.title'),
        budget: t('ai.budgets.title'),
    }[editing.value.kind];
});

async function saveDraft() {
    const target = editing.value;
    if (!target) return;
    draftBusy.value = true;
    draftErrors.value = {};
    const body = { ...draft.value };

    try {
        if (target.kind === 'provider') {
            if (target.id) {
                delete body.key;
                await ai.updateProvider(target.id, body);
            } else {
                await ai.createProvider(body);
            }
        } else if (target.kind === 'model') {
            await ai.updateModel(target.id, {
                ...body,
                context_window: blank(body.context_window),
                cost_input_per_million: blank(body.cost_input_per_million),
                cost_output_per_million: blank(body.cost_output_per_million),
                cost_per_web_search: blank(body.cost_per_web_search),
            });
        } else if (target.kind === 'profile') {
            const payload = { ...body, models: body.models.map(Number) };
            if (target.id) {
                delete payload.key;
                await ai.updateProfile(target.id, payload);
            } else {
                await ai.createProfile(payload);
            }
        } else {
            await ai.saveBudget({ ...body, warn_at_fraction: blank(body.warn_at_fraction) });
        }

        editing.value = null;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        draftErrors.value = errorsFrom(cause);
    } finally {
        draftBusy.value = false;
    }
}

function askToVerify(model) {
    verifying.value = model;
    confirmName.value = '';
}

async function verify() {
    const model = verifying.value;
    if (!model) return;
    verifyBusy.value = true;
    try {
        const result = await ai.verifyModel(model.id, model.mock
            ? {}
            : { authorised: true, confirm_model: confirmName.value });
        ui.toast(result.data.ok
            ? t('ai.models.verified')
            : t('ai.models.verifyFailed', { reason: result.data.failure }), result.data.ok ? 'success' : 'danger');
        verifying.value = null;
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        verifyBusy.value = false;
    }
}

/*
 * A USD figure the way a person reads one. The server keeps six decimals because a single
 * request can cost a fraction of a cent and a ceiling has to be able to bite on it; a screen
 * that prints `40.000000` for forty dollars is just harder to read. Trailing zeros past the
 * cents go, the significant ones stay.
 */
function usd(value) {
    if (value === null || value === undefined) return '—';
    const trimmed = String(value).replace(/(\.\d\d[0-9]*?)0+$/, '$1');
    return `${trimmed} USD`;
}

function classification(level) {
    return t(`ai.classification.${level}`, {}, level);
}

onMounted(async () => {
    await load();
    syncForm();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('ai.title')" :subtitle="t('ai.subtitle')" />

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="!picture" state="loading" :rows="5" />

        <template v-else>
            <UiCard>
                <template #header>
                    <div class="ai-state">
                        <StatusChip
                            :tone="picture.ready ? 'positive' : 'warning'"
                            :label="picture.ready ? t('ai.ready') : t('ai.notReady')"
                        />
                        <StatusChip
                            v-for="(fact, index) in facts"
                            :key="index"
                            :tone="fact.on ? 'positive' : 'neutral'"
                            :label="fact.on ? fact.yes : fact.no"
                        />
                        <StatusChip
                            v-if="gateway.configured"
                            :tone="gateway.on_private_network ? 'positive' : 'danger'"
                            :label="gateway.on_private_network
                                ? (gateway.on_loopback ? t('ai.gateway.onLoopback') : t('ai.gateway.onPrivateNetwork'))
                                : t('ai.gateway.offPrivateNetwork')"
                        />
                    </div>
                </template>

                <div v-if="blockers.length" class="ai-blockers">
                    <p class="t-label ai-blockers__title">{{ t('ai.inTheWay') }}</p>
                    <ul class="ai-blockers__list">
                        <li v-for="(line, index) in blockers" :key="index" class="t-body-sm">{{ line }}</li>
                    </ul>
                </div>
                <p v-else class="t-body-sm ai-muted">{{ picture.privacy.explained }}</p>
            </UiCard>

            <!-- ── Gateway ───────────────────────────────────────────────────────────── -->
            <UiCard :title="t('ai.gateway.title')">
                <template #actions>
                    <StatusChip
                        :tone="gateway.key ? 'positive' : 'neutral'"
                        :label="gateway.key ? t('ai.gateway.keySaved') : t('ai.gateway.keyMissing')"
                    />
                    <UiButton :loading="probing" :disabled="!gateway.configured" @click="probe">
                        {{ t('ai.gateway.probe') }}
                    </UiButton>
                </template>

                <form class="ai-form" @submit.prevent="saveGateway">
                    <UiField
                        :label="t('ai.gateway.address')"
                        :hint="t('ai.gateway.addressHint')"
                        :error="errors.url"
                        for-id="ai-url"
                        required
                    >
                        <UiInput
                            id="ai-url"
                            v-model="form.url"
                            dir="ltr"
                            placeholder="http://litellm:4000"
                            :invalid="Boolean(errors.url)"
                        />
                    </UiField>

                    <UiField :label="t('ai.gateway.key')" :hint="t('ai.gateway.keyHint')" :error="errors.key" for-id="ai-key">
                        <UiInput
                            id="ai-key"
                            v-model="form.key"
                            type="password"
                            dir="ltr"
                            autocomplete="off"
                            :placeholder="gateway.key || '—'"
                            :invalid="Boolean(errors.key)"
                        />
                    </UiField>

                    <div class="ai-form__pair">
                        <UiField :label="t('ai.gateway.connectTimeout')" for-id="ai-connect">
                            <UiInput id="ai-connect" v-model="form.timeout_connect" type="number" numeric />
                        </UiField>
                        <UiField :label="t('ai.gateway.readTimeout')" for-id="ai-read">
                            <UiInput id="ai-read" v-model="form.timeout_read" type="number" numeric />
                        </UiField>
                    </div>

                    <UiSwitch v-model="form.enabled" :label="t('ai.gateway.enabled')" />
                    <p class="t-body-sm ai-muted">{{ t('ai.gateway.enabledHint') }}</p>

                    <p v-if="errors._" class="t-body-sm ai-error" role="alert">{{ errors._ }}</p>

                    <div class="ai-actions">
                        <UiButton variant="primary" type="submit" :loading="busy">{{ t('app.save') }}</UiButton>
                        <span v-if="gateway.checked_at" class="t-body-sm ai-muted">
                            {{ t('ai.gateway.checkedAt') }}: {{ formatDate(gateway.checked_at, locale) }}
                        </span>
                    </div>
                </form>
            </UiCard>

            <!-- ── Privacy ───────────────────────────────────────────────────────────── -->
            <UiCard :title="t('ai.privacy.title')">
                <template #actions>
                    <StatusChip
                        :tone="privacy.protected ? 'positive' : 'warning'"
                        :label="privacy.protected ? t('ai.privacy.protected') : t('ai.privacy.approved')"
                    />
                </template>

                <p class="t-body-sm">{{ privacy.explained }}</p>
                <p class="t-body-sm ai-muted">
                    {{ t('ai.privacy.hostedCeiling') }}: {{ classification(privacy.hosted_ceiling) }}
                </p>

                <AlertBanner
                    v-if="!privacy.protected"
                    tone="warning"
                    :title="t('ai.privacy.approved')"
                    :body="t('ai.privacy.approvedWarning')"
                />

                <div class="ai-actions">
                    <UiButton
                        :variant="privacy.protected ? 'primary' : 'secondary'"
                        :disabled="privacy.protected || busy"
                        @click="savePrivacy('protected')"
                    >
                        {{ t('ai.privacy.protected') }}
                    </UiButton>
                    <UiButton :disabled="!privacy.protected || busy" @click="savePrivacy('approved')">
                        {{ t('ai.privacy.approved') }}
                    </UiButton>
                </div>
            </UiCard>

            <ConversationsKept />

            <!-- ── Providers ─────────────────────────────────────────────────────────── -->
            <UiCard :title="t('ai.providers.title')">
                <template #actions>
                    <UiButton @click="editProvider(null)">{{ t('ai.providers.add') }}</UiButton>
                </template>

                <StateBlock v-if="!providers.length" state="empty" :body="t('ai.providers.empty')" :retryable="false" />
                <div v-else class="ai-table__scroll">
                    <table class="ai-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ t('ai.providers.name') }}</th>
                            <th scope="col">{{ t('ai.providers.kind') }}</th>
                            <th scope="col">{{ t('ai.providers.approvedFor') }}</th>
                            <th scope="col">{{ t('ai.providers.effectiveCeiling') }}</th>
                            <th scope="col" class="ai-num">{{ t('ai.providers.models') }}</th>
                            <th scope="col">{{ t('ai.providers.enabled') }}</th>
                            <th scope="col"><span class="sr-only">{{ t('app.edit') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="provider in providers" :key="provider.key">
                            <th scope="row">
                                {{ provider.name }}
                                <StatusChip v-if="provider.local" tone="info" :label="t('ai.providers.local')" />
                            </th>
                            <td><bdi dir="ltr">{{ provider.kind }}</bdi></td>
                            <td>
                                <StatusChip
                                    :tone="provider.approved_for_nothing ? 'warning' : 'positive'"
                                    :label="provider.approved_for_nothing
                                        ? t('ai.providers.approvedForNothing')
                                        : classification(provider.approved_for)"
                                />
                            </td>
                            <td>{{ classification(provider.effective_ceiling) }}</td>
                            <td class="ai-num">{{ provider.models }}</td>
                            <td>
                                <StatusChip
                                    :tone="provider.enabled ? 'positive' : 'neutral'"
                                    :label="provider.enabled ? t('app.yes') : t('app.no')"
                                />
                            </td>
                            <td><UiButton size="sm" @click="editProvider(provider)">{{ t('app.edit') }}</UiButton></td>
                        </tr>
                    </tbody>
                    </table>
                </div>
            </UiCard>

            <!-- ── Models ────────────────────────────────────────────────────────────── -->
            <UiCard :title="t('ai.models.title')">
                <template #actions>
                    <UiSelect
                        v-model="discoverFor"
                        :aria-label="t('ai.providers.title')"
                        :options="providerOptions"
                        :placeholder="t('ai.providers.title')"
                        :disabled="!providers.length"
                    />
                    <UiButton :disabled="!discoverFor || busy || !gateway.configured" @click="discover">
                        {{ t('ai.models.discover') }}
                    </UiButton>
                </template>

                <p class="t-body-sm ai-muted">{{ t('ai.models.discoverNote') }}</p>

                <StateBlock v-if="!models.length" state="empty" :body="t('ai.models.empty')" :retryable="false" />
                <div v-else class="ai-table__scroll">
                    <table class="ai-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ t('ai.models.gatewayName') }}</th>
                            <th scope="col">{{ t('ai.providers.title') }}</th>
                            <th scope="col">{{ t('ai.models.supportsTools') }}</th>
                            <th scope="col">{{ t('ai.models.supportsTranscription') }}</th>
                            <th scope="col">{{ t('ai.models.supportsWebSearch') }}</th>
                            <th scope="col" class="ai-num">{{ t('ai.models.contextWindow') }}</th>
                            <th scope="col">{{ t('ai.models.priceKnown') }}</th>
                            <th scope="col">{{ t('ai.models.state') }}</th>
                            <th scope="col"><span class="sr-only">{{ t('ai.models.verify') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="model in models" :key="model.gateway_name">
                            <th scope="row"><bdi dir="ltr">{{ model.gateway_name }}</bdi></th>
                            <td><bdi dir="ltr">{{ model.provider ?? '—' }}</bdi></td>
                            <td>
                                <!-- Unknown is a third answer, not a no. -->
                                <StatusChip
                                    :tone="model.supports_tools === null ? 'neutral' : (model.supports_tools ? 'positive' : 'neutral')"
                                    :label="model.supports_tools === null
                                        ? t('ai.models.unknown')
                                        : (model.supports_tools ? t('app.yes') : t('app.no'))"
                                />
                            </td>
                            <td>
                                <!-- Until this says yes, a spoken question has nowhere to go. -->
                                <StatusChip
                                    :tone="model.supports_transcription ? 'positive' : 'neutral'"
                                    :label="model.supports_transcription === null
                                        ? t('ai.models.unknown')
                                        : (model.supports_transcription ? t('app.yes') : t('app.no'))"
                                />
                            </td>
                            <td>
                                <StatusChip
                                    :tone="model.supports_web_search ? 'positive' : 'neutral'"
                                    :label="model.supports_web_search === null
                                        ? t('ai.models.unknown')
                                        : (model.supports_web_search ? t('app.yes') : t('app.no'))"
                                />
                            </td>
                            <td class="ai-num">
                                <bdi dir="ltr">{{ model.context_window ?? '—' }}</bdi>
                            </td>
                            <td>
                                <StatusChip
                                    :tone="model.price_known ? 'positive' : 'warning'"
                                    :label="model.price_known ? t('ai.models.priceKnown') : t('ai.models.priceUnknown')"
                                />
                            </td>
                            <td>
                                <StatusChip
                                    :tone="model.generation_verified ? 'positive' : 'neutral'"
                                    :label="model.generation_verified
                                        ? t('ai.models.answered')
                                        : (model.listed ? t('ai.models.listed') : t('ai.models.notListed'))"
                                />
                            </td>
                            <td class="ai-row-actions">
                                <UiButton size="sm" @click="editModel(model)">{{ t('app.edit') }}</UiButton>
                                <UiButton
                                    size="sm"
                                    :disabled="!model.id || busy"
                                    @click="askToVerify(model)"
                                >
                                    {{ t('ai.models.verify') }}
                                </UiButton>
                            </td>
                        </tr>
                    </tbody>
                    </table>
                </div>
            </UiCard>

            <!-- ── Routing ───────────────────────────────────────────────────────────── -->
            <UiCard :title="t('ai.profiles.title')">
                <template #actions>
                    <UiButton :disabled="!models.length" @click="editProfile(null)">{{ t('ai.profiles.add') }}</UiButton>
                </template>

                <p class="t-body-sm ai-muted">{{ t('ai.profiles.orderHint') }}</p>

                <StateBlock v-if="!profiles.length" state="empty" :body="t('ai.profiles.empty')" :retryable="false" />
                <div v-else class="ai-table__scroll">
                    <table class="ai-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ t('ai.providers.name') }}</th>
                            <th scope="col">{{ t('ai.profiles.purpose') }}</th>
                            <th scope="col">{{ t('ai.profiles.carriesUpTo') }}</th>
                            <th scope="col" class="ai-num">{{ t('ai.providers.models') }}</th>
                            <th scope="col">{{ t('ai.providers.enabled') }}</th>
                            <th scope="col"><span class="sr-only">{{ t('app.edit') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="profile in profiles" :key="profile.key">
                            <th scope="row">{{ profile.name }}</th>
                            <td>{{ t(`ai.purpose.${profile.purpose}`, {}, profile.purpose) }}</td>
                            <td>{{ classification(profile.carries_up_to) }}</td>
                            <td class="ai-num">{{ profile.models }}</td>
                            <td>
                                <StatusChip
                                    :tone="profile.enabled ? 'positive' : 'neutral'"
                                    :label="profile.enabled ? t('app.yes') : t('app.no')"
                                />
                            </td>
                            <td><UiButton size="sm" @click="editProfile(profile)">{{ t('app.edit') }}</UiButton></td>
                        </tr>
                    </tbody>
                    </table>
                </div>
            </UiCard>

            <!-- ── Spending ──────────────────────────────────────────────────────────── -->
            <UiCard :title="t('ai.budgets.title')">
                <template #actions>
                    <UiButton @click="editBudget(null)">{{ t('app.add') }}</UiButton>
                </template>

                <StateBlock v-if="!budgets.length" state="empty" :body="t('ai.budgets.empty')" :retryable="false" />
                <div v-else class="ai-budgets">
                    <div v-for="budget in budgets" :key="`${budget.scope}-${budget.period}`" class="ai-budget">
                        <div class="ai-budget__head">
                            <p class="t-label facts-line">
                                <span>{{ budget.scope === 'global' ? t('ai.budgets.global') : t('ai.budgets.perUser') }}</span>
                                <span>{{ budget.period === 'daily' ? t('ai.budgets.daily') : t('ai.budgets.monthly') }}</span>
                            </p>
                            <StatusChip
                                v-if="budget.remaining === '0.000000'"
                                tone="danger"
                                :label="t('ai.budgets.spent')"
                            />
                            <StatusChip v-else-if="budget.warn" tone="warning" :label="t('ai.budgets.nearLimit')" />
                            <UiButton size="sm" @click="editBudget(budget)">{{ t('app.edit') }}</UiButton>
                        </div>
                        <ProgressBar
                            :percent="Number(budget.fraction) * 100"
                            :tone="budget.warn ? 'warning' : 'brand'"
                            :label="t('ai.budgets.committed')"
                        />
                        <dl class="ai-budget__figures">
                            <div>
                                <dt class="t-body-sm ai-muted">{{ t('ai.budgets.limit') }}</dt>
                                <dd class="t-body-sm ai-figure"><bdi dir="ltr">{{ usd(budget.limit) }}</bdi></dd>
                            </div>
                            <div>
                                <dt class="t-body-sm ai-muted">{{ t('ai.budgets.committed') }}</dt>
                                <dd class="t-body-sm ai-figure"><bdi dir="ltr">{{ usd(budget.committed) }}</bdi></dd>
                            </div>
                            <div>
                                <dt class="t-body-sm ai-muted">{{ t('ai.budgets.remaining') }}</dt>
                                <dd class="t-body-sm ai-figure"><bdi dir="ltr">{{ usd(budget.remaining) }}</bdi></dd>
                            </div>
                            <div v-if="budget.unmeasured !== '0.000000'">
                                <dt class="t-body-sm ai-muted">{{ t('ai.budgets.unmeasured') }}</dt>
                                <dd class="t-body-sm ai-figure"><bdi dir="ltr">{{ usd(budget.unmeasured) }}</bdi></dd>
                            </div>
                        </dl>
                        <p v-if="budget.unmeasured !== '0.000000'" class="t-body-sm ai-muted">
                            {{ t('ai.budgets.unmeasuredHint') }}
                        </p>
                    </div>
                </div>
            </UiCard>
        </template>

        <!-- Providers, models, routing and limits: four short forms over endpoints that do the
             validating, so the screen sends what was typed rather than second-guessing it. -->
        <UiModal :open="editing !== null" :title="editorTitle" size="lg" @close="editing = null">
            <template v-if="editing">
                <form class="ai-form" @submit.prevent="saveDraft">
                    <UiField
                        v-if="editing.kind !== 'budget' && editing.id === null"
                        :label="t('ai.models.gatewayName')"
                        :error="draftErrors.key"
                        for-id="d-key"
                        required
                    >
                        <UiInput id="d-key" v-model="draft.key" dir="ltr" placeholder="openai" />
                    </UiField>

                    <template v-if="editing.kind !== 'budget'">
                        <UiField :label="t('ai.providers.name')" :error="draftErrors.name" for-id="d-name" required>
                            <UiInput id="d-name" v-model="draft.name" />
                        </UiField>
                        <UiField :label="`${t('ai.providers.name')} (العربية)`" :error="draftErrors.name_ar" for-id="d-name-ar" required>
                            <UiInput id="d-name-ar" v-model="draft.name_ar" />
                        </UiField>
                    </template>

                    <template v-if="editing.kind === 'provider'">
                        <UiField :label="t('ai.providers.kind')" :error="draftErrors.kind" for-id="d-kind">
                            <UiSelect id="d-kind" v-model="draft.kind" :options="kindOptions" />
                        </UiField>
                        <UiSwitch v-model="draft.is_local" :label="t('ai.providers.local')" />
                        <p class="t-body-sm ai-muted">{{ t('ai.providers.localHint') }}</p>
                        <UiField
                            :label="t('ai.providers.approvedFor')"
                            :hint="t('ai.privacy.protectedHint')"
                            :error="draftErrors.max_classification"
                            for-id="d-level"
                        >
                            <UiSelect id="d-level" v-model="draft.max_classification" :options="levelOptions" />
                        </UiField>
                    </template>

                    <template v-if="editing.kind === 'model'">
                        <UiField :label="t('ai.models.contextWindow')" :error="draftErrors.context_window" for-id="d-ctx">
                            <UiInput id="d-ctx" v-model="draft.context_window" type="number" numeric />
                        </UiField>
                        <div class="ai-form__pair">
                            <UiField
                                :label="t('ai.models.costIn')"
                                :hint="t('ai.models.priceUnknownHint')"
                                :error="draftErrors.cost_input_per_million"
                                for-id="d-cost-in"
                            >
                                <UiInput id="d-cost-in" v-model="draft.cost_input_per_million" dir="ltr" inputmode="decimal" />
                            </UiField>
                            <UiField :label="t('ai.models.costOut')" :error="draftErrors.cost_output_per_million" for-id="d-cost-out">
                                <UiInput id="d-cost-out" v-model="draft.cost_output_per_million" dir="ltr" inputmode="decimal" />
                            </UiField>
                        </div>
                        <UiField :label="t('ai.models.supportsTools')" for-id="d-tools">
                            <UiSelect
                                id="d-tools"
                                :model-value="draft.supports_tools === null ? '' : String(draft.supports_tools)"
                                :options="[
                                    { value: '', label: t('ai.models.unknown') },
                                    { value: 'true', label: t('app.yes') },
                                    { value: 'false', label: t('app.no') },
                                ]"
                                @update:model-value="draft.supports_tools = $event === '' ? null : $event === 'true'"
                            />
                        </UiField>
                        <UiField
                            :label="t('ai.models.supportsTranscription')"
                            :hint="t('ai.models.supportsTranscriptionHint')"
                            for-id="d-transcribe"
                        >
                            <UiSelect
                                id="d-transcribe"
                                :model-value="draft.supports_transcription === null ? '' : String(draft.supports_transcription)"
                                :options="[
                                    { value: '', label: t('ai.models.unknown') },
                                    { value: 'true', label: t('app.yes') },
                                    { value: 'false', label: t('app.no') },
                                ]"
                                @update:model-value="draft.supports_transcription = $event === '' ? null : $event === 'true'"
                            />
                        </UiField>
                        <UiField
                            :label="t('ai.models.supportsWebSearch')"
                            :hint="t('ai.models.supportsWebSearchHint')"
                            :error="draftErrors.supports_web_search"
                            for-id="d-web-search"
                        >
                            <UiSelect
                                id="d-web-search"
                                :model-value="draft.supports_web_search === null ? '' : String(draft.supports_web_search)"
                                :options="[
                                    { value: '', label: t('ai.models.unknown') },
                                    { value: 'true', label: t('app.yes') },
                                    { value: 'false', label: t('app.no') },
                                ]"
                                @update:model-value="draft.supports_web_search = $event === '' ? null : $event === 'true'"
                            />
                        </UiField>
                        <UiField
                            v-if="draft.supports_web_search"
                            :label="t('ai.models.costSearch')"
                            :hint="t('ai.models.costSearchHint')"
                            :error="draftErrors.cost_per_web_search"
                            for-id="d-cost-search"
                        >
                            <UiInput id="d-cost-search" v-model="draft.cost_per_web_search" dir="ltr" inputmode="decimal" />
                        </UiField>
                    </template>

                    <template v-if="editing.kind === 'profile'">
                        <UiField :label="t('ai.profiles.purpose')" :error="draftErrors.purpose" for-id="d-purpose">
                            <UiSelect id="d-purpose" v-model="draft.purpose" :options="purposeOptions" />
                        </UiField>
                        <UiField :label="t('ai.profiles.carriesUpTo')" :error="draftErrors.max_classification" for-id="d-carries">
                            <UiSelect id="d-carries" v-model="draft.max_classification" :options="levelOptions" />
                        </UiField>
                        <UiField
                            :label="t('ai.profiles.order')"
                            :hint="t('ai.profiles.orderHint')"
                            :error="draftErrors.models"
                            for-id="d-models"
                        >
                            <select id="d-models" v-model="draft.models" class="select ai-multi" multiple size="5">
                                <option v-for="option in modelOptions" :key="option.value" :value="option.value">
                                    {{ option.label }}
                                </option>
                            </select>
                        </UiField>
                    </template>

                    <template v-if="editing.kind === 'budget'">
                        <UiField :label="t('ai.budgets.scope')" :error="draftErrors.scope" for-id="d-scope">
                            <UiSelect
                                id="d-scope"
                                v-model="draft.scope"
                                :options="[
                                    { value: 'global', label: t('ai.budgets.global') },
                                    { value: 'user', label: t('ai.budgets.perUser') },
                                ]"
                            />
                        </UiField>
                        <UiField :label="t('ai.budgets.period')" :error="draftErrors.period" for-id="d-period">
                            <UiSelect
                                id="d-period"
                                v-model="draft.period"
                                :options="[
                                    { value: 'monthly', label: t('ai.budgets.monthly') },
                                    { value: 'daily', label: t('ai.budgets.daily') },
                                ]"
                            />
                        </UiField>
                        <div class="ai-form__pair">
                            <UiField :label="t('ai.budgets.limit')" :error="draftErrors.limit_usd" for-id="d-limit" required>
                                <UiInput id="d-limit" v-model="draft.limit_usd" dir="ltr" inputmode="decimal" />
                            </UiField>
                            <UiField :label="t('ai.budgets.warnAt')" :error="draftErrors.warn_at_fraction" for-id="d-warn">
                                <UiInput id="d-warn" v-model="draft.warn_at_fraction" dir="ltr" inputmode="decimal" />
                            </UiField>
                        </div>
                    </template>

                    <UiSwitch v-model="draft.is_enabled" :label="t('ai.providers.enabled')" />
                    <p v-if="draftErrors._" class="t-body-sm ai-error" role="alert">{{ draftErrors._ }}</p>
                </form>
            </template>

            <template #footer>
                <UiButton @click="editing = null">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="draftBusy" @click="saveDraft">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>

        <!-- The one dialog in this application that spends money. -->
        <UiModal :open="verifying !== null" :title="t('ai.models.verifyTitle')" @close="verifying = null">
            <template v-if="verifying">
                <p v-if="verifying.mock" class="t-body-sm">{{ t('ai.models.verifyMock') }}</p>
                <template v-else>
                    <!-- The banner names the model, so a dialog opened from the wrong row is
                         visibly the wrong dialog before anything is typed into it. -->
                    <AlertBanner
                        tone="warning"
                        :title="verifying.gateway_name"
                        :body="t('ai.models.verifyBody', { provider: verifying.provider })"
                    />
                    <UiField :label="t('ai.models.verifyConfirm')" for-id="ai-confirm" required>
                        <UiInput id="ai-confirm" v-model="confirmName" dir="ltr" autocomplete="off" />
                    </UiField>
                </template>
            </template>

            <template #footer>
                <UiButton @click="verifying = null">{{ t('app.cancel') }}</UiButton>
                <UiButton
                    variant="primary"
                    :loading="verifyBusy"
                    :disabled="verifying && !verifying.mock && confirmName !== verifying.gateway_name"
                    @click="verify"
                >
                    {{ t('ai.models.verify') }}
                </UiButton>
            </template>
        </UiModal>
    </PageBody>
</template>

<style scoped>
.ai-state {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2);
}

.ai-blockers__title {
    color: var(--warning-text);
    margin-block-end: var(--space-2);
}

.ai-blockers__list {
    margin: 0;
    padding-inline-start: var(--space-4);
    display: grid;
    gap: var(--space-1);
}

.ai-form {
    display: grid;
    gap: var(--space-3);
    max-width: 560px;
}

.ai-form__pair {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: var(--space-3);
}

.ai-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
}

.ai-muted {
    color: var(--text-muted);
}

.ai-error {
    color: var(--danger-text);
}

.ai-table {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
}

.ai-table th,
.ai-table td {
    text-align: start;
    padding: var(--space-2) var(--space-3);
    border-block-end: 1px solid var(--border);
    vertical-align: middle;
}

.ai-table thead th {
    color: var(--text-muted);
    font-weight: 500;
    white-space: nowrap;
}

.ai-num {
    text-align: var(--side-of-figures);
}

.ai-row-actions {
    display: flex;
    gap: var(--space-2);
}

.ai-multi {
    min-height: 120px;
    padding: var(--space-2);
}

.ai-figure {
    font-variant-numeric: tabular-nums;
    font-weight: 500;
}

.ai-budgets {
    display: grid;
    gap: var(--space-4);
}

.ai-budget__head {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    margin-block-end: var(--space-2);
}

.ai-budget__figures {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-4);
    margin: var(--space-2) 0 0;
}

.ai-budget__figures dd {
    margin: 0;
}

.ai-table__scroll {
    /* A grid or flex item will not go below its content's min-content width without this,
       and the content here is a table that is wider than a phone. */
    min-width: 0;
    max-width: 100%;
    /*
     * And `position: relative`, which is not decoration. An absolutely positioned descendant
     * is clipped by a scroll container only when that container is its containing block, and
     * these tables carry `.sr-only` labels, which are `position: absolute`. Without this they
     * sat at their static position inside the scrolled table, escaped the scroller, and
     * stretched `documentElement.scrollWidth` to 908 px on a 390 px phone — the whole page
     * sliding sideways because of three one-pixel spans nobody can see.
     */
    position: relative;
}

@media (max-width: 640px) {
    .ai-form__pair {
        grid-template-columns: 1fr;
    }

    /*
     * The scroll belongs to a wrapper, not to the table.
     *
     * `display: block; overflow-x: auto` on the `<table>` itself does not contain it: a block
     * box with `overflow: auto` still takes its min-content width from its contents, and a
     * table's min-content width is the sum of its columns' minimums. So each of these three
     * tables sized the document and /admin/ai scrolled sideways as a whole page at 375 px and
     * 390 px, against the repository's own rule that no page does between 375 and 1280. It
     * also cost the table its semantics: `display: block` on a `<table>` drops the table role
     * in several screen readers, so the three admin tables stopped being tables.
     */
    .ai-table__scroll {
        overflow-x: auto;
    }
}
</style>
