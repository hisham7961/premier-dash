<script setup>
/*
 * The assistant's connection: can a question be answered, what does it cost, and what may leave.
 *
 * "AI: on" would be a lie five different ways, so what leads is one word, ready or not, and beside it on the signal exactly
 * what is in the way, a sentence each. A reader can tell from the top of the screen which single thing to do next. What was
 * spent of the limit stands with it. Then who receives what, which models answer and who is asked first, each a row that
 * says only what differs; the address, the key and the waiting times are written once and are folded.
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
import WhoAnswers from '../../components/access/WhoAnswers.vue';
import WayThrough from '../../components/access/WayThrough.vue';
import { computed, onMounted, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import AskOnce from '../../components/legal/AskOnce.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import FoldedLines from '../../components/layout/FoldedLines.vue';
import PageComing from '../../components/layout/PageComing.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiIcon from '../../components/UiIcon.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import ConversationsKept from '../../components/ConversationsKept.vue';
import ProgressBar from '../../components/ProgressBar.vue';
import { ai } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { ApiError } from '../../api/client.js';

const ui = useUiStore();
const { t, tn, locale } = useI18n();
const { asked, ask, answer } = useAsk();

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

/* The four facts that have to be true before a question can be answered, and where the gateway stands. A false one is not hidden. */
const facts = computed(() => {
    const g = gateway.value;
    if (!g) return [];

    return [
        { key: 'set', on: g.configured, value: t(g.configured ? 'ai.gateway.configured' : 'ai.gateway.notConfigured') },
        { key: 'on', on: g.enabled, value: t(g.enabled ? 'ai.gateway.enabled' : 'ai.gateway.disabled') },
        { key: 'checked', on: g.connection_checked, value: t(g.connection_checked ? 'ai.gateway.checked' : 'ai.gateway.notChecked'), when: g.checked_at },
        { key: 'answered', on: g.generation_verified, value: t(g.generation_verified ? 'ai.gateway.generated' : 'ai.gateway.notGenerated'), when: g.generated_at },
        ...(g.configured ? [{ key: 'where', on: g.on_private_network, value: t(g.on_private_network ? (g.on_loopback ? 'ai.gateway.onLoopback' : 'ai.gateway.onPrivateNetwork') : 'ai.gateway.offPrivateNetwork') }] : []),
    ];
});

/** Where the gateway stands is no step on the way to an answer, so it is said under the drawing of them. */
const where = computed(() => facts.value.find(({ key }) => key === 'where') ?? null);
const gates = computed(() => facts.value.filter(({ key }) => key !== 'where').map(({ key, on, value, when }) => ({ key, on, says: value, when: when ? formatDate(when, locale.value) : null })));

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
    if (mode === 'approved' && !await ask({
        title: t('ai.privacy.approved'), body: t('ai.privacy.approvedWarning'), action: t('ai.privacy.approve'), danger: true,
    })) return;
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
    editing.value = { kind: 'provider', id: provider?.id ?? null, about: provider?.name ?? null };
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
    editing.value = { kind: 'model', id: model.id, about: model.gateway_name };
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
    isReordered.value = false;
    editing.value = { kind: 'profile', id: profile?.id ?? null, about: profile?.name ?? null };
    draftErrors.value = {};
    draft.value = profile
        ? {
            name: profile.name_en,
            name_ar: profile.name_ar,
            purpose: profile.purpose,
            max_classification: profile.carries_up_to,
            is_enabled: profile.enabled,
            // The whole order goes with every save, so what stands in it is what is on record.
            models: (profile.steps ?? []).map((step) => String(step.ai_model_id)),
        }
        : { key: '', name: '', name_ar: '', purpose: 'chat', max_classification: 'internal', is_enabled: false, models: [] };
}

function editBudget(budget) {
    editing.value = { kind: 'budget', id: null, about: budget ? budgetName(budget) : null };
    draftErrors.value = {};
    draft.value = budget
        ? { scope: budget.scope, period: budget.period, limit_usd: budget.limit, warn_at_fraction: '0.8', is_enabled: true }
        : { scope: 'global', period: 'monthly', limit_usd: '', warn_at_fraction: '0.8', is_enabled: true };
}

/* ── The order models are asked in ──────────────────────────────────────────────────────── */

const nameOfModel = (id) => modelOptions.value.find(({ value }) => value === id)?.label ?? id;
const addable = computed(() => modelOptions.value.filter(({ value }) => !(draft.value.models ?? []).includes(value)));
function askAlso(id) {
    if (id) draft.value.models = [...draft.value.models, id];
}
/** The dialog sees what is typed and chosen; the order is pressed, and it is told of that here. */
const isReordered = ref(false);

function askEarlier(at) {
    isReordered.value = true;
    const order = [...draft.value.models];
    [order[at - 1], order[at]] = [order[at], order[at - 1]];
    draft.value.models = order;
}
function askNoMore(at) {
    isReordered.value = true;
    draft.value.models = draft.value.models.filter((id, index) => index !== at);
}

const yesOrNo = computed(() => [
    { value: '', label: t('ai.models.unknown') },
    { value: 'true', label: t('app.yes') },
    { value: 'false', label: t('app.no') },
]);
/** The three things a model may or may not do. Unknown is a third answer, not a no. */
const CAN = [
    { field: 'supports_tools', id: 'd-tools', label: 'ai.models.supportsTools', hint: null },
    { field: 'supports_transcription', id: 'd-transcribe', label: 'ai.models.supportsTranscription', hint: 'ai.models.supportsTranscriptionHint' },
    { field: 'supports_web_search', id: 'd-web-search', label: 'ai.models.supportsWebSearch', hint: 'ai.models.supportsWebSearchHint' },
];

/** What saving comes to, beside its button. */
const editorSays = computed(() => {
    const { kind } = editing.value ?? {};
    if (kind === 'provider') {
        const level = classification(draft.value.max_classification);
        if (!draft.value.is_enabled) return t('ai.providers.saysOff');

        return draft.value.max_classification === 'none' ? t('ai.providers.saysNothing') : t(draft.value.is_local ? 'ai.providers.saysLocal' : 'ai.providers.saysUpTo', { level });
    }
    if (kind === 'model') return blank(draft.value.cost_input_per_million) === null || blank(draft.value.cost_output_per_million) === null ? t('ai.models.priceUnknownHint') : null;
    if (kind === 'profile') return t('ai.profiles.orderHint');

    return kind === 'budget' ? t('ai.budgets.says') : null;
});

/** The record under the title, for the row it was opened from lies under the window. */
const editorAbout = computed(() => editing.value?.about ?? null);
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

/* ── What each row says ─────────────────────────────────────────────────────────────────── */

const said = (parts) => parts.filter(Boolean).join('. ');
const number = (value) => formatNumber(value, { locale: locale.value });

/** What a provider receives. That it is in use is the usual state and is not said. */
const providerSays = (provider) => said([
    provider.enabled ? null : t('ai.notInUse'),
    provider.approved_for_nothing ? t('ai.providers.approvedForNothing') : `${t('ai.providers.approvedFor')}: ${classification(provider.approved_for)}`,
    provider.approved_for_nothing || provider.effective_ceiling === provider.approved_for ? null : `${t('ai.providers.effectiveCeiling')}: ${classification(provider.effective_ceiling)}`,
    provider.local ? t('ai.providers.local') : null,
    provider.approved_at ? `${t('ai.providers.approvedAt')} ${formatDate(provider.approved_at, locale.value)}` : null,
]);
/** What a model is known to do, and what nobody has established. */
const modelCan = (model) => {
    const names = (answer) => CAN.filter(({ field }) => model[field] === answer).map(({ label }) => t(label));
    const can = names(true);
    const open = names(null);

    return said([
        can.length ? t('ai.models.can', { what: formatList(can, locale.value) }) : null,
        open.length ? t('ai.models.notKnown', { what: formatList(open, locale.value) }) : null,
        model.context_window ? `${t('ai.models.contextWindow')} ${number(model.context_window)}` : null,
    ]);
};
const modelStands = (model) => said([
    model.enabled === false ? t('ai.notInUse') : null,
    model.generation_verified ? null : t(model.listed ? 'ai.models.listed' : 'ai.models.notListed'),
    model.price_known ? null : t('ai.models.priceUnknown'),
]);
const profileSays = (profile) => said([
    profile.enabled ? null : t('ai.notInUse'),
    `${t('ai.profiles.carriesUpTo')}: ${classification(profile.carries_up_to)}`,
    (profile.steps ?? []).length ? `${t('ai.profiles.order')}: ${profile.steps.map((step) => step.gateway_name ?? step.model).join(locale.value === 'ar' ? '، ثم ' : ', then ')}` : tn('ai.profiles.modelCount', profile.models ?? 0),
]);
/** What every purpose has in common is said once over them. */
const allRouted = computed(() => (profiles.value.length > 1 && new Set(profiles.value.map(profileSays)).size === 1 ? profileSays(profiles.value[0]) : null));
const profileLine = (profile) => {
    // Its own name is needed only where two of them serve one purpose.
    const isShared = profiles.value.filter((one) => one.purpose === profile.purpose).length > 1;

    return said([isShared ? profile.name : null, allRouted.value ? null : profileSays(profile)]);
};

/** The three columns of the drawing: what is asked, the models in the order they are asked in, and whose they are. */
const asks = computed(() => profiles.value.map((row) => ({ key: row.key, row, isOff: !row.enabled, level: row.carries_up_to, order: (row.steps ?? []).map(({ ai_model_id: id }) => id) })));
const answerers = computed(() => models.value.map((row) => ({ key: row.id, row, isOff: row.enabled === false, of: row.provider })));
const owners = computed(() => providers.value.map((row) => ({ key: row.key, row, isOff: !row.enabled, level: row.approved_for, reaches: row.effective_ceiling })));

/* ── What was spent ─────────────────────────────────────────────────────────────────────── */

const isSpent = (budget) => budget.remaining === '0.000000';
const budgetName = (budget) => `${t(budget.scope === 'global' ? 'ai.budgets.global' : 'ai.budgets.perUser')}, ${t(budget.period === 'daily' ? 'ai.budgets.daily' : 'ai.budgets.monthly')}`;
/** The limit closest to its end leads. */
const tightest = computed(() => [...budgets.value].sort((one, other) => Number(other.fraction) - Number(one.fraction))[0] ?? null);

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
        <PageHeader :title="t('ai.title')" :purpose="t('ai.subtitle')" />

        <PageComing v-if="blocked || !picture" :state="blocked ? state : 'loading'" form="step" :wide="8" @retry="load" />

        <template v-else>
            <div class="first">
                <Tile rank="lead" class="first__state" :title="t('ai.state')">
                    <p class="lead lead--state">{{ t(picture.ready ? 'ai.answers' : 'ai.answersNot') }}</p>
                    <WayThrough class="first__way" :gates="gates" :arrived="picture.ready" />
                    <p v-if="where" class="quiet" :class="{ bad: !where.on }">{{ where.value }}</p>
                    <template v-if="!blockers.length" #foot>
                        <UiButton variant="primary" :loading="probing" :disabled="!gateway.configured" @click="probe">{{ t('ai.gateway.probe') }}</UiButton>
                        <p class="quiet">{{ t('ai.gateway.probeNote') }}</p>
                    </template>
                </Tile>

                <Tile v-if="blockers.length" rank="signal" :title="t('ai.inTheWay')">
                    <ul class="blockers"><li v-for="(line, index) in blockers" :key="index">{{ line }}</li></ul>
                    <!-- Asking the gateway is how most of these are found out or found gone, so it stands with them. -->
                    <template #foot>
                        <UiButton variant="primary" :loading="probing" :disabled="!gateway.configured" @click="probe">{{ t('ai.gateway.probe') }}</UiButton>
                        <p class="way__note">{{ t('ai.gateway.probeNote') }}</p>
                    </template>
                </Tile>

                <Tile :title="t('ai.budgets.title')" :period="tightest ? budgetName(tightest) : null">
                    <template #acts><UiButton v-if="tightest" size="sm" :aria-label="`${t('app.edit')}: ${budgetName(tightest)}`" @click="editBudget(tightest)">{{ t('app.edit') }}</UiButton><UiButton size="sm" variant="ghost" :aria-label="`${t('app.add')}: ${t('ai.budgets.title')}`" @click="editBudget(null)">{{ t('app.add') }}</UiButton></template>
                    <p v-if="!tightest">{{ t('ai.budgets.empty') }}</p>
                    <template v-else>
                        <p class="lead"><bdi dir="ltr" class="num">{{ usd(tightest.committed) }}</bdi><span class="lead__of">{{ t('ai.budgets.of', { limit: usd(tightest.limit) }) }}</span></p>
                        <ProgressBar class="bar" :height="6" :percent="Number(tightest.fraction) * 100" :tone="tightest.warn ? 'warning' : 'brand'" :label="t('ai.budgets.committed')" />
                        <p>{{ t('ai.budgets.remaining') }} <bdi dir="ltr">{{ usd(tightest.remaining) }}</bdi></p>
                        <p v-if="isSpent(tightest) || tightest.warn" class="bad">{{ t(isSpent(tightest) ? 'ai.budgets.spent' : 'ai.budgets.nearLimit') }}</p>
                        <p v-if="tightest.unmeasured !== '0.000000'" class="quiet">{{ t('ai.budgets.unmeasured') }} <bdi dir="ltr">{{ usd(tightest.unmeasured) }}</bdi>. {{ t('ai.budgets.unmeasuredHint') }}</p>
                        <!-- The other limits, a line each: the one closest to its end is told above. -->
                        <ul v-if="budgets.length > 1" class="limits">
                            <li v-for="budget in budgets.filter((one) => one !== tightest)" :key="`${budget.scope}-${budget.period}`">
                                <p>{{ budgetName(budget) }}<span class="quiet"><bdi dir="ltr">{{ usd(budget.committed) }}</bdi> {{ t('ai.budgets.of', { limit: usd(budget.limit) }) }}</span><span class="quiet">{{ t('ai.budgets.remaining') }} <bdi dir="ltr">{{ usd(budget.remaining) }}</bdi></span><span v-if="budget.unmeasured !== '0.000000'" class="quiet">{{ t('ai.budgets.unmeasured') }} <bdi dir="ltr">{{ usd(budget.unmeasured) }}</bdi>. {{ t('ai.budgets.unmeasuredHint') }}</span><span v-if="isSpent(budget) || budget.warn" class="quiet bad">{{ t(isSpent(budget) ? 'ai.budgets.spent' : 'ai.budgets.nearLimit') }}</span></p>
                                <UiButton size="sm" :aria-label="`${t('app.edit')}: ${budgetName(budget)}`" @click="editBudget(budget)">{{ t('app.edit') }}</UiButton>
                            </li>
                        </ul>
                    </template>
                </Tile>
            </div>

            <Tile :title="t('ai.whoAnswers')" :wide="12">
                <p v-if="allRouted" class="rows__all">{{ allRouted }}</p>
                <WhoAnswers :asks="asks" :models="answerers" :providers="owners" :words="{ ask: t('ai.profiles.title'), model: t('ai.models.title'), provider: t('ai.providers.title'), first: t('ai.profiles.first'), later: t('ai.profiles.later') }">
                    <template #ask="{ one: { row } }">
                        <div class="node">
                            <button type="button" :aria-label="`${t('app.edit')}: ${row.name}, ${t(`ai.purpose.${row.purpose}`, {}, row.purpose)}`" @click="editProfile(row)">{{ t(`ai.purpose.${row.purpose}`, {}, row.purpose) }}<UiIcon name="chevron" :size="16" /></button><span v-if="profileLine(row)" class="quiet">{{ profileLine(row) }}</span>
                        </div>
                    </template>
                    <template #model="{ one: { row } }">
                        <div class="node">
                            <button type="button" :aria-label="`${t('app.edit')}: ${row.gateway_name}`" @click="editModel(row)"><bdi dir="ltr">{{ row.gateway_name }}</bdi><UiIcon name="chevron" :size="16" /></button><span v-if="modelCan(row)" class="quiet">{{ modelCan(row) }}</span><span v-if="modelStands(row)" class="quiet bad">{{ modelStands(row) }}</span>
                        </div>
                        <UiButton class="node__act" size="sm" :aria-label="`${t('ai.models.verify')}: ${row.gateway_name}`" :disabled="!row.id || busy" @click="askToVerify(row)">{{ t('ai.models.verify') }}</UiButton>
                    </template>
                    <template #provider="{ one: { row } }">
                        <div class="node">
                            <button type="button" :aria-label="`${t('app.edit')}: ${row.name}`" @click="editProvider(row)"><bdi>{{ row.name }}</bdi><UiIcon name="chevron" :size="16" /></button><span class="quiet"><bdi dir="ltr">{{ row.kind }}</bdi>. {{ tn('ai.profiles.modelCount', row.models ?? 0) }}</span><span class="quiet" :class="{ bad: row.enabled && row.approved_for_nothing }">{{ providerSays(row) }}</span>
                        </div>
                    </template>
                    <template #ask-foot>
                        <p v-if="!profiles.length" class="quiet">{{ t('ai.profiles.empty') }}</p>
                        <UiButton size="sm" :disabled="!models.length" @click="editProfile(null)">{{ t('ai.profiles.add') }}</UiButton>
                        <p class="quiet">{{ t('ai.profiles.orderHint') }}</p>
                    </template>
                    <template #model-foot>
                        <p v-if="!models.length" class="quiet">{{ t('ai.models.empty') }}</p>
                        <UiField :label="t('ai.models.readOf')" :hint="t('ai.models.discoverNote')" for-id="ai-read-of">
                            <div class="read"><UiSelect id="ai-read-of" v-model="discoverFor" class="read__of" :options="providerOptions" :placeholder="t('ai.models.readOfWhich')" :disabled="!providers.length" />
                            <UiButton :disabled="!discoverFor || busy || !gateway.configured" @click="discover">{{ t('ai.models.discover') }}</UiButton></div>
                        </UiField>
                    </template>
                    <template #provider-foot>
                        <p v-if="!providers.length" class="quiet">{{ t('ai.providers.empty') }}</p>
                        <UiButton size="sm" @click="editProvider(null)">{{ t('ai.providers.add') }}</UiButton>
                    </template>
                </WhoAnswers>
            </Tile>

            <!-- What is decided once: a line each with what holds now, and the way in is open until it is set up. -->
            <Tile :title="t('ai.rules')" :wide="12">
            <FoldedLines class="settled">
                <FoldedPart :label="t('ai.privacy.title')" :says="`${t(privacy.protected ? 'ai.privacy.protected' : 'ai.privacy.approved')}. ${t('ai.privacy.hostedCeiling')}: ${classification(privacy.hosted_ceiling)}`" :open="!privacy.protected">
                    <div class="now">
                        <p>{{ privacy.explained }}</p>
                        <p v-if="!privacy.protected" class="bad">{{ t('ai.privacy.approvedWarning') }}</p>
                        <!-- One act, the one that would change it: widening asks once, going back to protected does not. -->
                        <UiButton v-if="privacy.protected" size="sm" :disabled="busy" @click="savePrivacy('approved')">{{ t('ai.privacy.approve') }}</UiButton>
                        <UiButton v-else variant="primary" :disabled="busy" @click="savePrivacy('protected')">{{ t('ai.privacy.protected') }}</UiButton>
                    </div>
                </FoldedPart>
                <ConversationsKept />
                <FoldedPart :label="t('ai.gateway.title')" :says="gateway.configured ? `${gateway.address}. ${t(gateway.key ? 'ai.gateway.keySaved' : 'ai.gateway.keyMissing')}` : t('ai.gateway.notConfigured')" :open="!gateway.configured">
                <form class="form" @submit.prevent="saveGateway">
                    <UiField :label="t('ai.gateway.address')" :hint="t('ai.gateway.addressHint')" :error="errors.url" for-id="ai-url" required>
                        <UiInput id="ai-url" v-model="form.url" dir="ltr" placeholder="http://litellm:4000" :invalid="Boolean(errors.url)" />
                    </UiField>
                    <UiField :label="t('ai.gateway.key')" :hint="t('ai.gateway.keyHint')" :error="errors.key" for-id="ai-key">
                        <UiInput id="ai-key" v-model="form.key" type="password" dir="ltr" autocomplete="off" :placeholder="gateway.key || '—'" :invalid="Boolean(errors.key)" />
                    </UiField>
                    <div class="form__pair">
                        <UiField :label="t('ai.gateway.connectTimeout')" :error="errors.timeout_connect" for-id="ai-connect"><UiInput id="ai-connect" v-model="form.timeout_connect" type="number" numeric /></UiField>
                        <UiField :label="t('ai.gateway.readTimeout')" :error="errors.timeout_read" for-id="ai-read"><UiInput id="ai-read" v-model="form.timeout_read" type="number" numeric /></UiField>
                    </div>
                    <div>
                        <UiSwitch v-model="form.enabled" :label="t('ai.gateway.enabled')" />
                        <p class="quiet">{{ t('ai.gateway.enabledHint') }}</p>
                    </div>
                    <p v-if="errors._" class="bad" role="alert">{{ errors._ }}</p>
                    <div><UiButton variant="primary" type="submit" :loading="busy">{{ t('app.save') }}</UiButton></div>
                </form>
                </FoldedPart>
            </FoldedLines>
            </Tile>
        </template>

        <!--
            Providers, models, routing and limits: four short forms over endpoints that do the
            validating, so the screen sends what was typed rather than second-guessing it. What decides stands first; names
            that are written once are folded.
        -->
        <ActDialog
            :open="editing !== null"
            :holds="editing?.kind === 'profile' && isReordered"
            :title="editorTitle"
            :about="editorAbout"
            :body="editorSays"
            :action="t('app.save')"
            :busy="draftBusy"
            :refusals="draftErrors._ ? [draftErrors._] : []"
            @close="editing = null"
            @done="saveDraft"
        >
            <div v-if="editing" class="form">
                <UiField v-if="editing.kind !== 'budget' && editing.id === null" :label="t('ai.models.gatewayName')" :hint="t('ai.models.newHint')" :error="draftErrors.key" for-id="d-key" required>
                    <UiInput id="d-key" v-model="draft.key" dir="ltr" placeholder="openai" />
                </UiField>

                <template v-if="editing.kind === 'provider'">
                    <UiField :label="t('ai.providers.approvedFor')" :hint="t('ai.privacy.protectedHint')" :error="draftErrors.max_classification" for-id="d-level">
                        <UiSelect id="d-level" v-model="draft.max_classification" :options="levelOptions" />
                    </UiField>
                    <UiField :label="t('ai.providers.kind')" :error="draftErrors.kind" for-id="d-kind">
                        <UiSelect id="d-kind" v-model="draft.kind" :options="kindOptions" />
                    </UiField>
                    <div>
                        <UiSwitch v-model="draft.is_local" :label="t('ai.providers.local')" />
                        <p class="quiet">{{ t('ai.providers.localHint') }}</p>
                    </div>
                </template>

                <template v-if="editing.kind === 'model'">
                    <div class="form__pair">
                        <UiField :label="t('ai.models.costIn')" :error="draftErrors.cost_input_per_million" for-id="d-cost-in">
                            <UiInput id="d-cost-in" v-model="draft.cost_input_per_million" dir="ltr" inputmode="decimal" />
                        </UiField>
                        <UiField :label="t('ai.models.costOut')" :error="draftErrors.cost_output_per_million" for-id="d-cost-out">
                            <UiInput id="d-cost-out" v-model="draft.cost_output_per_million" dir="ltr" inputmode="decimal" />
                        </UiField>
                    </div>
                    <UiField v-for="can in CAN" :key="can.field" :label="t(can.label)" :hint="can.hint ? t(can.hint) : null" :error="draftErrors[can.field]" :for-id="can.id">
                        <UiSelect
                            :id="can.id"
                            :model-value="draft[can.field] === null ? '' : String(draft[can.field])"
                            :options="yesOrNo"
                            @update:model-value="draft[can.field] = $event === '' ? null : $event === 'true'"
                        />
                    </UiField>
                    <UiField v-if="draft.supports_web_search" :label="t('ai.models.costSearch')" :hint="t('ai.models.costSearchHint')" :error="draftErrors.cost_per_web_search" for-id="d-cost-search">
                        <UiInput id="d-cost-search" v-model="draft.cost_per_web_search" dir="ltr" inputmode="decimal" />
                    </UiField>
                    <UiField :label="t('ai.models.contextWindow')" :error="draftErrors.context_window" for-id="d-ctx">
                        <UiInput id="d-ctx" v-model="draft.context_window" type="number" numeric />
                    </UiField>
                </template>

                <template v-if="editing.kind === 'profile'">
                    <UiField :label="t('ai.profiles.purpose')" :error="draftErrors.purpose" for-id="d-purpose">
                        <UiSelect id="d-purpose" v-model="draft.purpose" :options="purposeOptions" />
                    </UiField>
                    <UiField :label="t('ai.profiles.carriesUpTo')" :error="draftErrors.max_classification" for-id="d-carries">
                        <UiSelect id="d-carries" v-model="draft.max_classification" :options="levelOptions" />
                    </UiField>
                    <UiField :label="t('ai.profiles.order')" :error="draftErrors.models" for-id="d-models">
                        <ol v-if="draft.models.length" class="order">
                            <li v-for="(id, index) in draft.models" :key="id">
                                <bdi dir="ltr">{{ nameOfModel(id) }}</bdi>
                                <UiButton v-if="index > 0" size="sm" variant="ghost" :aria-label="`${t('ai.profiles.askEarlier')}: ${nameOfModel(id)}`" @click="askEarlier(index)">{{ t('ai.profiles.askEarlier') }}</UiButton>
                                <UiButton size="sm" variant="ghost" :aria-label="`${t('ai.profiles.askNoMore')}: ${nameOfModel(id)}`" @click="askNoMore(index)">{{ t('ai.profiles.askNoMore') }}</UiButton>
                            </li>
                        </ol>
                        <UiSelect id="d-models" model-value="" :options="addable" :placeholder="t('ai.profiles.askAlso')" :disabled="!addable.length" @update:model-value="askAlso" />
                    </UiField>
                </template>

                <template v-if="editing.kind === 'budget'">
                    <UiField :label="t('ai.budgets.limit')" :error="draftErrors.limit_usd" for-id="d-limit" required>
                        <UiInput id="d-limit" v-model="draft.limit_usd" dir="ltr" inputmode="decimal" />
                    </UiField>
                    <div class="form__pair">
                        <UiField :label="t('ai.budgets.scope')" :error="draftErrors.scope" for-id="d-scope">
                            <UiSelect id="d-scope" v-model="draft.scope" :options="[{ value: 'global', label: t('ai.budgets.global') }, { value: 'user', label: t('ai.budgets.perUser') }]" />
                        </UiField>
                        <UiField :label="t('ai.budgets.period')" :error="draftErrors.period" for-id="d-period">
                            <UiSelect id="d-period" v-model="draft.period" :options="[{ value: 'monthly', label: t('ai.budgets.monthly') }, { value: 'daily', label: t('ai.budgets.daily') }]" />
                        </UiField>
                    </div>
                    <UiField :label="t('ai.budgets.warnAt')" :hint="t('ai.budgets.warnHint')" :error="draftErrors.warn_at_fraction" for-id="d-warn">
                        <UiInput id="d-warn" v-model="draft.warn_at_fraction" dir="ltr" inputmode="decimal" />
                    </UiField>
                </template>

                <div v-if="editing.kind !== 'budget'" class="form__pair">
                    <UiField :label="t('ai.providers.name')" :error="draftErrors.name" for-id="d-name" required><UiInput id="d-name" v-model="draft.name" /></UiField>
                    <UiField :label="`${t('ai.providers.name')} (العربية)`" :error="draftErrors.name_ar" for-id="d-name-ar" required><UiInput id="d-name-ar" v-model="draft.name_ar" /></UiField>
                </div>
                <UiSwitch v-model="draft.is_enabled" :label="t('ai.providers.enabled')" />
            </div>
        </ActDialog>

        <!-- The one dialog in this application that spends money. -->
        <ActDialog
            :open="verifying !== null"
            :title="verifying?.mock ? t('ai.models.verify') : t('ai.models.verifyTitle')"
            :about="verifying?.gateway_name"
            :body="verifying?.mock ? t('ai.models.verifyMock') : t('ai.models.verifyBody', { provider: verifying?.provider ?? '' })"
            :action="t('ai.models.verify')"
            :busy="verifyBusy"
            :missing="verifying !== null && !verifying.mock && confirmName !== verifying.gateway_name"
            @close="verifying = null"
            @done="verify"
        >
            <UiField v-if="verifying && !verifying.mock" :label="t('ai.models.verifyConfirm')" for-id="ai-confirm" required>
                <UiInput id="ai-confirm" v-model="confirmName" dir="ltr" autocomplete="off" />
            </UiField>
        </ActDialog>
        <AskOnce :asked="asked" @answer="answer" />
    </PageBody>
</template>

<style scoped>
.first { display: grid; gap: var(--space-2); }
.first > :deep(*) { grid-column: auto; }
@media (min-width: 1100px) { .first { grid-template-columns: minmax(0, 8fr) minmax(0, 4fr); } .first > .first__state, .first > :nth-child(2):last-child { grid-row: span 2; } }
.first :deep(.tile__foot) .quiet { margin-block-start: var(--space-2); }
.first .first__way { gap: var(--space-3); margin-block: var(--space-6) var(--space-4); }
.first .lead.lead--state { font-size: var(--type-6); font-weight: var(--weight-lead); }
.first p { margin: 0; line-height: var(--leading-body); }
.first .lead { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); font-size: var(--type-4); font-weight: 500; line-height: var(--leading-head); }
.lead__of { font-size: var(--type-2); font-weight: 400; color: var(--text-3); }
.blockers, .order { margin: 0; padding: 0; list-style: none; }
.blockers { display: grid; gap: var(--space-2); font-weight: 500; line-height: var(--leading-body); }
.bar { margin-block: var(--space-3) var(--space-2); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.bad, .quiet.bad { color: var(--warning-text); }
.now { display: grid; justify-items: start; gap: var(--space-3); max-width: 46rem; line-height: var(--leading-body); }
.now p { margin: 0; }
.node { display: grid; justify-items: start; gap: var(--space-1); min-inline-size: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.node button { display: flex; align-items: center; gap: var(--space-2); padding: 0; border: 0; background: none; color: var(--text); font: inherit; font-weight: var(--weight-name); text-align: start; cursor: pointer; }
.node button :deep(svg) { flex: none; color: var(--text-3); }
html[dir='rtl'] .node button :deep(svg) { transform: scaleX(-1); }
/* The whole of a node is the press. */
.node button { position: static; }
.node button::after { content: ''; position: absolute; inset: 0; border-radius: var(--corner-inner); }
.node button:hover::after { background: color-mix(in srgb, var(--text) 5%, transparent); }
.node button:focus-visible { outline: none; }
.node button:focus-visible::after { outline: 2px solid var(--text); }
.node__act { position: relative; z-index: 1; grid-column: 1; justify-self: start; }
.settled :deep(.fold--part) { background: none; }
.limits { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.limits li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); }
.limits .quiet { display: block; }
.rows__all { margin: 0 0 var(--space-4); line-height: var(--leading-body); color: var(--text-2); }
.first .way__note { margin-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.read { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.read__of { width: auto; min-width: 180px; }
.form { display: grid; gap: var(--space-4); max-width: 560px; }
.form__pair { display: grid; gap: var(--space-4); }
@media (min-width: 600px) { .form__pair { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: end; } }
.order { display: grid; gap: var(--space-1); margin-block-end: var(--space-2); counter-reset: order; }
.order li { display: flex; align-items: center; gap: var(--space-1); }
.order li > bdi { flex: 1; min-width: 0; overflow-wrap: anywhere; }
</style>
