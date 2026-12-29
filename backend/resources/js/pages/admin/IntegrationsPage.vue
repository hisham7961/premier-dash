<script setup>
/*
 * Outside services: what this platform sends to somebody else's, to whom, and whether it was ever proven.
 *
 * How many are turned on leads, with the stream that goes to each of them; what a service does, how it stands and the act
 * that sets it up stand at the end of its own stream. What may leave with a fault rises into the foot of it, or the one that
 * needs somebody. A service that is set up has then a tile of its own: which key it holds and since when, and its acts. The address and the key are
 * written in a dialog, because they are written once and not read.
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
import AskOnce from '../../components/legal/AskOnce.vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import FactList from '../../components/legal/FactList.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Outlets from '../../components/access/Outlets.vue';
import Tile from '../../components/layout/Tile.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiButton from '../../components/UiButton.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import StateBlock from '../../components/StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime, formatList, formatNumber } from '../../lib/format.js';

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
const at = (moment) => formatDateTime(moment, locale.value);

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

const factsOf = (provider) => [
    { key: 'how', label: t('admin.integrations.standing'), value: standing(provider), sentence: true },
    ...Object.entries(provider.public_fields ?? {}).map(([key, spec]) => ({ key, label: label(spec, 'label'), value: provider.public_config?.[key] })),
    { key: 'secret', label: t('admin.integrations.storedKey'), value: provider.secret_last_four ? t('admin.odoo.keyInstalled', { last4: provider.secret_last_four }) : null, note: provider.secret_set_at ? `${t('admin.integrations.storedOn')} ${at(provider.secret_set_at)}` : null, sentence: true },
    { key: 'checked', label: t('admin.integrations.lastChecked'), value: provider.last_checked_at ? at(provider.last_checked_at) : null },
];

/** What leaves with a fault, by name, or that nothing does beyond the fault. */
function leaves(provider) {
    const wide = WIDENS.filter((field) => provider.privacy_policy?.[field]);

    return wide.length === 0
        ? t('admin.integrations.onlyTheFault')
        : formatList(wide.map((field) => t(`admin.integrations.privacy.${field}`)), locale.value);
}

/* ── What leads ─────────────────────────────────────────────────────────────────────────── */

const on = computed(() => providers.value.filter((provider) => provider.is_enabled));
/** The one that is sent the faults of this platform, where one is set up. */
const reports = computed(() => providers.value.find((provider) => takesReports(provider) && provider.is_configured && provider.is_enabled) ?? null);
const waits = computed(() => providers.value.find(isWrong) ?? null);

/** Each of them as the end of a stream. */
const ends = computed(() => providers.value.map((provider) => ({
    key: provider.provider,
    provider,
    name: label(provider, 'label'),
    says: provider.last_error_code ? failure(provider) : standing(provider),
    state: !provider.is_configured ? 'none' : provider.last_error_code ? 'wrong' : provider.is_enabled ? 'on' : 'off',
})));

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
        <PageHeader :title="t('admin.integrations.title')" />

        <StateBlock v-if="blocked" :state="state" page @retry="load" />
        <StateBlock v-else-if="!data" state="loading" :rows="4" />

        <template v-else>
            <Gripping form="bay" :wide="5" :reach="64" :rows="[320, 200]">
                <template #lead="{ grips }">
                    <Tile rank="lead" :title="t('admin.integrations.turnedOn')" :wide="12" :grips="grips">
                        <div class="leads">
                            <div class="leads__says">
                                <p class="lead big"><bdi>{{ formatNumber(on.length, { locale }) }}</bdi><span class="lead__of">{{ t('admin.sync.ofAll', { total: formatNumber(providers.length, { locale }) }) }}</span></p>
                                <p>{{ on.length ? formatList(on.map((provider) => label(provider, 'label')), locale) : t('admin.integrations.noneOn') }}</p>
                            </div>
                            <Outlets :services="ends" :row="112">
                                <template #end="{ service }"><span class="does">{{ label(service.provider, 'what_it_does') }}</span></template>
                                <template #act="{ service }">
                                    <UiButton v-if="service.provider.is_configured" :aria-label="`${t('app.edit')}: ${service.name}`" @click="write(service.provider)">{{ t('app.edit') }}</UiButton>
                                    <UiButton v-else :aria-label="`${t('admin.integrations.setUp')}: ${service.name}`" @click="write(service.provider)">{{ t('admin.integrations.setUp') }}</UiButton>
                                </template>
                            </Outlets>
                        </div>
                    </Tile>
                </template>
                <template #beside>
                    <Tile v-if="waits" rank="signal" :title="label(waits, 'label')" :wide="12">
                        <p class="wrong">{{ waits.last_error_code ? failure(waits) : t('admin.integrations.onUnverified') }}</p>
                        <p class="why">{{ waits.last_error_code ? waits.last_error_detail : t('admin.integrations.neverChecked') }}</p>
                    </Tile>
                    <!-- What goes out with a fault, where a service takes faults at all: it is the owner's to widen. -->
                    <Tile v-else hue="teal" :title="t('admin.integrations.leaving')" :wide="12">
                        <p class="wrong">{{ reports ? leaves(reports) : t('admin.integrations.nothing') }}</p>
                        <p class="why">{{ t('admin.integrations.privacyWhy') }}</p>
                    </Tile>
                </template>
                <Tile v-if="note" :title="t('admin.integrations.howItGoes')" :wide="12">
                    <p class="why">{{ note }}</p>
                    <p class="why">{{ t('admin.integrations.saveSays') }}</p>
                </Tile>
            </Gripping>
            <p v-if="problemSaid && !writing && !providers.some((provider) => provider.is_configured && provider.provider === problemAt)" class="wrong-line" role="alert">{{ problemSaid }}</p>
            <div v-if="providers.some((provider) => provider.is_configured)" class="first">
                <Tile v-for="provider in providers.filter((one) => one.is_configured)" :key="provider.provider" :title="label(provider, 'label')" :wide="takesReports(provider) ? 12 : 6">
                    <div class="service">
                    <FactList :facts="factsOf(provider)" />

                    <p v-if="provider.last_error_code" class="wrong-line" role="alert">{{ failure(provider) }} <bdi v-if="provider.last_error_detail">{{ provider.last_error_detail }}</bdi></p>
                    <p v-if="problemSaid && problemAt === provider.provider && !writing" class="wrong-line" role="alert">{{ problemSaid }}</p>
                    <p v-if="verified[provider.provider]" role="status" :class="{ 'wrong-line': !verified[provider.provider].ok }">
                        {{ (locale === 'ar' ? verified[provider.provider].detail_ar : verified[provider.provider].detail) ?? '' }}
                    </p>

                    <div class="acts">
                        <UiSwitch
                            :model-value="provider.is_enabled"
                            :label="t(takesReports(provider) ? 'admin.integrations.enabled' : 'admin.integrations.signInEnabled')"
                            :disabled="busy === `${provider.provider}:enabled`"
                            @update:model-value="toggleEnabled(provider, $event)"
                        />
                        <UiButton v-if="takesReports(provider)" :loading="busy === `${provider.provider}:verify`" @click="verify(provider)">{{ t('admin.integrations.verify') }}</UiButton>
                    </div>
                    <!-- Said before it is pressed: the only way to prove an address is to send something to it. -->
                    <p class="quiet">{{ takesReports(provider) ? t('admin.integrations.verifySends') : t('admin.integrations.errors.needs_a_real_sign_in') }}</p>

                    <!-- Off by default, each one the owner's own decision, and the six that widen stand apart from the two that narrow. -->
                    <FoldedPart v-if="takesReports(provider)" :label="t('admin.integrations.privacyHeading')" :says="leaves(provider)">
                        <p class="quiet">{{ t('admin.integrations.privacyWhy') }}</p>
                        <ul v-for="group in [provider.privacy_fields.filter((field) => WIDENS.includes(field)), provider.privacy_fields.filter((field) => !WIDENS.includes(field))]" :key="group[0]" class="switches">
                            <li v-for="field in group" :key="`${field}:${drawn}`">
                                <UiSwitch
                                    :model-value="Boolean(provider.privacy_policy?.[field])"
                                    :label="t(`admin.integrations.privacy.${field}`)"
                                    :disabled="busy === `${provider.provider}:privacy:${field}`"
                                    @update:model-value="togglePrivacy(provider, field, $event)"
                                />
                                <p class="quiet">{{ t(`admin.integrations.privacyWhat.${field}`) }}</p>
                            </li>
                        </ul>
                    </FoldedPart>
                    </div>
                </Tile>
            </div>
        </template>

        <ActDialog
            :open="writing !== null"
            holds
            :title="writing ? label(writing, 'label') : ''"
            :body="t('admin.integrations.saveSays')"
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
.first { display: grid; gap: var(--space-2); }
.leads { display: grid; align-items: center; gap: var(--space-5); }
@media (min-width: 900px) { .leads { grid-template-columns: minmax(200px, 1fr) 4fr; } }
.leads p { margin: 0; color: var(--text-2); line-height: var(--leading-body); }
.service { display: flex; flex-direction: column; align-items: stretch; block-size: 100%; }
@media (min-width: 1100px) { .first { grid-template-columns: repeat(12, minmax(0, 1fr)); } }
.first p { margin: 0; line-height: var(--leading-body); }
.leads .lead { color: var(--text); display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); font-size: var(--figure-great); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.lead__of { font-size: var(--type-4); font-weight: 400; color: var(--text-3); }
.wrong { margin: 0; margin-block-end: var(--space-2); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.wrong-line { margin: var(--space-3) 0 0; color: var(--critical); line-height: var(--leading-body); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3); margin-block-start: var(--space-4); }
.does { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.why { margin: 0; max-width: 46rem; line-height: var(--leading-body); color: var(--text-2); }
.why + .why { margin-block-start: var(--space-2); }
.quiet { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.form { display: grid; gap: var(--space-4); }
.switches { display: grid; gap: var(--space-4); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.switches + .switches { margin-block-start: var(--space-6); }
.switches .quiet { margin-block-start: var(--space-1); }
@media (min-width: 900px) { .switches { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.is-gripping .leads { padding-block-end: calc(var(--space-7) + var(--space-6)); }
</style>
