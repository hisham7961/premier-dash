<script setup>
/*
 * Outside services: what this platform sends to somebody else's, to whom, and whether it was ever proven.
 *
 * How many are in use leads, and under it a track for each service: its key is stored, it is turned on, it was proven to answer. A track is
 * whole as far as the service has come. The service that is pressed is read beside its next step; in a small window it opens in its own row.
 * The address and the key are written in a dialog, because they are written once and not read.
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
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import AskOnce from '../../components/legal/AskOnce.vue';
import ServiceHeld from '../../components/access/ServiceHeld.vue';
import ServiceNext from '../../components/access/ServiceNext.vue';
import ServiceTracks from '../../components/access/ServiceTracks.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import StateBlock from '../../components/StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { inOneLine } from '../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';

const { t, locale } = useI18n();
const ui = useUiStore();
const { asked, ask, answer } = useAsk();

const { data, state, load, blocked } = useResource((signal) => admin.integrations(signal), { immediate: true });

const providers = computed(() => data.value?.data ?? []);
const note = computed(() => (locale.value === 'ar' ? data.value?.meta?.note_ar : data.value?.meta?.note) ?? null);

const busy = ref(null);
/** What the server would not have, as codes: `missing:FIELD` belongs beside that field, the rest beside the act. */
const problems = ref([]);
const problemAt = ref(null);
/** What the last test came to, by service. */
const verified = ref({});

/*
 * What is being written, and of which service. The key is empty, always, and never seeded from the answer: there is nothing
 * to seed it from. A blank box that means "leave the stored key alone" is the only honest rendering of a key the server will
 * not return.
 */
const writing = ref(null);
const draft = ref({ public: {}, secret: '' });

function write(provider) {
    problems.value = [];
    draft.value = { public: { ...(provider.public_config ?? {}) }, secret: '' };
    writing.value = provider;
}

async function act(provider, key, run) {
    problems.value = [];
    problemAt.value = provider.provider;
    busy.value = `${provider.provider}:${key}`;

    try {
        const response = await run();
        if (Array.isArray(response?.data)) data.value = response;
        return response;
    } catch (error) {
        problems.value = error?.payload?.problems ?? ['request_failed'];
        return null;
    } finally {
        busy.value = null;
    }
}

async function save() {
    const provider = writing.value;
    const payload = { public_config: draft.value.public };

    // An untouched box leaves the stored key alone. Sending '' would clear it, and a reader who
    // pressed Save after changing an unrelated field would have disconnected their monitoring.
    if (draft.value.secret.trim()) payload.secret = draft.value.secret.trim();

    if (!await act(provider, 'save', () => admin.updateIntegration(provider.provider, payload))) return;
    writing.value = null;
    ui.toast(t('app.saved'), 'success');
}

function toggleEnabled(provider, next) {
    return act(provider, 'enabled', () => admin.setIntegrationEnabled(provider.provider, { is_enabled: next }));
}

/** A switch that was pressed and not meant, or not taken by the server, is drawn anew as it stands on record. */
const drawn = ref(0);

/** What has left cannot be fetched back, so widening asks once. Narrowing does not. */
async function togglePrivacy(provider, field, next) {
    if (next && WIDENS.includes(field)) {
        const yes = await ask({
            title: t(`admin.integrations.privacy.${field}`),
            body: t('admin.integrations.widenConfirm', { what: t(`admin.integrations.privacyWhat.${field}`), name: label(provider, 'label') }),
            action: t('admin.integrations.widen'),
            danger: true,
        });
        if (!yes) {
            drawn.value += 1;
            return;
        }
    }
    await act(provider, `privacy:${field}`, () => admin.setIntegrationPrivacy(provider.provider, {
        privacy_policy: { ...(provider.privacy_policy ?? {}), [field]: next },
    }));
    drawn.value += 1;
}

async function verify(provider) {
    const response = await act(provider, 'verify', () => admin.verifyIntegration(provider.provider));
    if (response) verified.value = { ...verified.value, [provider.provider]: response.data ?? null };
    // Why a test failed is on record with the service, so it is read again either way.
    await load();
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
/** A service that takes reports, and not one that signs people in: only the first can be tried without a person. */
const takesReports = (provider) => (provider.privacy_fields ?? []).length > 0;
const day = (moment) => (moment ? formatDate(moment, locale.value) : null);

/*
 * Three states reported separately, because collapsing them is how a key with a trailing space gets
 * a green tick. "Set up" says a key is stored. "On" says it is used. "Checked" says somebody proved
 * the key works, and only the third is evidence.
 */
function standing(provider) {
    if (!provider.is_configured) return t('admin.integrations.notConfigured');
    if (!provider.is_enabled) return t(takesReports(provider) ? 'admin.integrations.configuredOff' : 'admin.integrations.signInOff');
    if (!takesReports(provider)) return t('admin.integrations.signInOn');

    return t(provider.verified_at ? 'admin.integrations.onVerified' : 'admin.integrations.onUnverified');
}

const isWrong = (provider) => Boolean(provider.last_error_code) || (provider.is_enabled && takesReports(provider) && !provider.verified_at);
const failure = (provider) => t(`admin.integrations.errors.${provider.last_error_code}`, {}, provider.last_error_code);

/** What leaves with a fault, by name, or that nothing does beyond the fault. */
function leaves(provider) {
    const wide = WIDENS.filter((field) => provider.privacy_policy?.[field]);

    return wide.length === 0
        ? t('admin.integrations.onlyTheFault')
        : formatList(wide.map((field) => t(`admin.integrations.privacy.${field}`)), locale.value);
}

/* ── What leads ─────────────────────────────────────────────────────────────────────────── */

const on = computed(() => providers.value.filter((provider) => provider.is_enabled));
/** The one that needs somebody: it answers with a fault, or it sends and nobody has tried it. */
const waits = computed(() => providers.value.find(isWrong) ?? null);

const markOf = (provider) => {
    if (!provider.is_configured) return 'none';
    if (provider.last_error_code) return 'wrong';
    if (!provider.is_enabled) return 'off';

    return isWrong(provider) ? 'unproven' : 'on';
};

/** The three things that are true of a service or not, each with its day where the server keeps one. */
function stepsOf(provider) {
    const { is_configured: isSetUp, is_enabled: isOn, verified_at: provenAt, last_error_code: error } = provider;
    const step = (key, isDone, isNext, says) => ({ key, state: isDone ? 'done' : isNext ? 'next' : 'ahead', says: says ?? t(`admin.integrations.steps.${isDone ? 'yes' : isNext ? 'next' : 'notYet'}`) });
    const proof = error
        ? { key: 'proven', state: 'wrong', says: failure(provider) }
        : !takesReports(provider) && isOn
            ? { key: 'proven', state: 'unknown', says: t('admin.integrations.steps.bySigningIn') }
            : step('proven', isSetUp && Boolean(provenAt), isOn, day(provenAt));

    return [step('stored', isSetUp, true, day(provider.secret_set_at)), step('on', isOn, isSetUp), proof];
}

function sinceOf(provider) {
    if (provider.last_error_code) return day(provider.last_checked_at);
    const from = day(provider.verified_at ?? provider.secret_set_at);

    return from ? t('admin.integrations.since', { day: from }) : null;
}

/** Each service as its row says it, and as the piece beside says it. */
const services = computed(() => providers.value.map((provider) => ({
    key: provider.provider,
    provider,
    name: label(provider, 'label'),
    purpose: t(`admin.integrations.for.${takesReports(provider) ? 'reports' : 'signIn'}`),
    does: label(provider, 'what_it_does'),
    standing: provider.last_error_code ? failure(provider) : standing(provider),
    // Since when: the day it was proven, was tried in vain, or its key was stored.
    says: inOneLine([provider.last_error_code ? failure(provider).replace(/\.$/, '') : standing(provider), sinceOf(provider)], locale.value),
    why: provider.last_error_code ? provider.last_error_detail : isWrong(provider) ? t('admin.integrations.neverChecked') : null,
    state: markOf(provider),
    steps: stepsOf(provider),
    takesReports: takesReports(provider),
    isSetUp: provider.is_configured,
    isOn: provider.is_enabled,
})));
const steps = computed(() => ['stored', 'on', 'proven'].map((key) => t(`admin.integrations.steps.${key}`)));

const narrow = useNarrow();
/** `undefined` until somebody presses. Under a wide list one is always read, the one that needs somebody first; in a small window every row is closed. */
const pressed = ref(undefined);
const open = computed({
    get: () => (pressed.value !== undefined ? pressed.value : narrow.value ? null : (waits.value ?? on.value[0] ?? providers.value[0])?.provider ?? null),
    set: (key) => { pressed.value = key; },
});
const chosen = computed(() => services.value.find(({ key }) => key === open.value) ?? (narrow.value ? null : services.value[0]) ?? null);
/** The piece with the next step: of the service that is read, and in a small window of the one that waits, until its row is open. */
const beside = computed(() => (narrow.value ? services.value.find(({ key }) => key === waits.value?.provider && key !== open.value) : chosen.value) ?? null);
const isBusyWith = (service) => (busy.value?.startsWith(`${service.key}:`) ? busy.value.slice(service.key.length + 1) : null);
const nextOf = (service) => ({
    service,
    busy: isBusyWith(service),
    refused: problemSaid.value && problemAt.value === service.key && !writing.value ? problemSaid.value : null,
    tried: verified.value[service.key] ? { ok: verified.value[service.key].ok, says: (locale.value === 'ar' ? verified.value[service.key].detail_ar : verified.value[service.key].detail) ?? '' } : null,
});
const heldOf = (service) => ({
    service,
    provider: service.provider,
    widens: WIDENS,
    leaves: leaves(service.provider),
    waits: isBusyWith(service)?.startsWith('privacy:') ? isBusyWith(service).slice(8) : null,
    note: note.value,
    onPrivacy: (field, next) => togglePrivacy(service.provider, field, next),
});

const isMissing = (field) => problems.value.includes(`missing:${field}`);
/** The test of a service says why it failed on the service's own line, so that is not repeated here. */
const problemSaid = computed(() => {
    const [first] = problems.value;
    if (first === undefined || busy.value !== null) return null;
    const code = first.startsWith('missing:') ? 'missing_required_field' : first;

    return t(`admin.integrations.problems.${code}`, {}, t('admin.integrations.problems.request_failed'));
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.integrations.title')" :purpose="t('admin.integrations.subtitle')" />

        <StateBlock v-if="blocked" :state="state" page @retry="load" />
        <PageComing v-else-if="!data" state="loading" form="whole" />

        <template v-else>
            <TileGrid>
                <Tile rank="lead" :title="t('admin.integrations.turnedOn')" :wide="12">
                    <ServiceTracks v-model:chosen="open" :services="services" :steps="steps" :label="t('admin.integrations.title')" :in-place="narrow">
                        <template #first><span class="count"><bdi>{{ formatNumber(on.length, { locale }) }}</bdi><small>{{ t('admin.sync.ofAll', { total: formatNumber(providers.length, { locale }) }) }}</small></span></template>
                        <template #open="{ service }">
                            <div class="opened">
                                <ServiceNext v-bind="nextOf(service)" in-row @write="write(service.provider)" @toggle="toggleEnabled(service.provider, $event)" @verify="verify(service.provider)" />
                                <ServiceHeld :key="drawn" v-bind="heldOf(service)" />
                            </div>
                        </template>
                    </ServiceTracks>
                </Tile>
                <Tile v-if="beside" class="beside" v-bind="isWrong(beside.provider) ? { rank: 'signal' } : { hue: 'sky' }" :title="beside.name" :wide="5"><ServiceNext v-bind="nextOf(beside)" @write="write(beside.provider)" @toggle="toggleEnabled(beside.provider, $event)" @verify="verify(beside.provider)" /></Tile>
                <Tile v-if="chosen && !narrow" :title="t(chosen.isSetUp ? 'admin.integrations.held' : 'admin.integrations.asks')" :wide="7"><ServiceHeld :key="`${chosen.key}:${drawn}`" v-bind="heldOf(chosen)" /></Tile>
            </TileGrid>
        </template>

        <ActDialog
            :open="writing !== null"
            holds
            :title="writing ? label(writing, 'label') : ''"
            :body="note ?? t('admin.integrations.saveSays')"
            :action="t('app.save')"
            :busy="busy === `${writing?.provider}:save`"
            :refusals="writing && problemSaid ? [problemSaid] : []"
            @close="writing = null"
            @done="save"
        >
            <div v-if="writing" class="form">
                <UiField
                    v-for="(spec, key) in writing.public_fields"
                    :key="key"
                    :label="label(spec, 'label')"
                    :required="spec.required"
                    :for-id="`service-${key}`"
                    :error="isMissing(key) ? t('admin.integrations.required') : null"
                >
                    <UiInput :id="`service-${key}`" v-model="draft.public[key]" dir="ltr" />
                </UiField>
                <UiField
                    v-if="writing.secret_field"
                    :label="label(writing.secret_field, 'label')"
                    :hint="t(writing.secret_last_four ? 'admin.integrations.secretReplaceHint' : 'admin.integrations.secretHint')"
                    for-id="service-secret"
                    :error="isMissing('secret') ? t('admin.integrations.required') : null"
                >
                    <UiInput id="service-secret" v-model="draft.secret" type="password" dir="ltr" autocomplete="off" :placeholder="writing.secret_last_four ? t('admin.integrations.unchanged') : ''" />
                </UiField>
            </div>
        </ActDialog>
        <AskOnce :asked="asked" @answer="answer" />
    </PageBody>
</template>

<style scoped>
.count { display: flex; align-items: baseline; gap: var(--space-2); padding-inline-start: var(--space-4); font-size: var(--figure-great); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.count small { font-size: var(--type-4); font-weight: 400; color: var(--text-3); }
.opened { display: grid; gap: var(--space-5); padding-block: var(--space-1) var(--space-2); }
/* What is held grows as it is opened, and the next step beside it stays as large as what it says. */
.beside:has(+ .tile details[open]) { align-self: start; }
.form { display: grid; gap: var(--space-4); }
@media (max-width: 640px) { .count { padding-inline-start: 0; } }
</style>
