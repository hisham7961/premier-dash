<script setup>
/*
 * How one account talks to its Odoo, which version that is, and what each protocol said when the server
 * was asked.
 *
 * Which protocol a version has, what an account lacks to sign in and in which words that is said are the
 * server's to decide. This sends a choice and draws the answer. What the account speaks, what its server
 * says of itself and what somebody entered are shown apart, because the state worth seeing is the three
 * of them disagreeing.
 */
import { computed, ref, watch } from 'vue';
import FoldedPart from '../legal/FoldedPart.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiSelect from '../UiSelect.vue';
import AlertBanner from '../AlertBanner.vue';
import StatusChip from '../StatusChip.vue';
import { admin } from '../../api/endpoints.js';
import { ApiError } from '../../api/client.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';
import { inOneLine, saidIn } from '../../lib/bilingual.js';
import { formatDateTime } from '../../lib/format.js';

const props = defineProps({
    account: { type: Object, required: true },
    /** `meta.choices` of the list of accounts, so that this cannot drift from what the server speaks. */
    choices: { type: Object, default: null },
});

const emit = defineEmits(['saved']);

const { t, locale } = useI18n();
const ui = useUiStore();

const TONES = { answers: 'positive', refuses: 'danger', not_asked: 'warning', not_there: 'neutral' };

// A select cannot hold null, so the empty string is this screen's "not said".
const draft = ref({
    protocol: props.account.protocol ?? 'json2',
    protocol_mode: props.account.protocol_mode ?? 'automatic',
    configured_series: props.account.configured_series ?? '',
    hosting_type: props.account.server?.hosting_type ?? '',
    edition: props.account.server?.edition ?? '',
    auth_login: props.account.auth_login ?? '',
});
const busy = ref(false);
const errors = ref({});
/** What the last save was warned about, beside what stands against the account in any case. */
const warned = ref([]);

// A test moves an account in automatic mode as well, and the choice shown has to be the one in force.
watch(() => [props.account.protocol, props.account.protocol_mode], ([protocol, mode]) => {
    draft.value.protocol = protocol ?? 'json2';
    draft.value.protocol_mode = mode ?? 'automatic';
});

const automatic = computed(() => draft.value.protocol_mode === 'automatic');
const nameOf = (protocol) => t(`admin.odoo.protocol.name.${protocol}`, {}, protocol);
const notSaid = computed(() => ({ value: '', label: t('admin.odoo.protocol.notSaid') }));
const named = (values, group) => (values ?? []).map((value) => ({ value, label: t(`admin.odoo.protocol.${group}.${value}`, {}, value) }));

const options = computed(() => ({
    modes: named(['automatic', 'manual'], 'choice'),
    protocols: named(props.choices?.protocols ?? ['json2', 'jsonrpc', 'xmlrpc'], 'name'),
    // "Follow the server" and not a blank, which reads as a version.
    series: [{ value: '', label: t('admin.odoo.protocol.followsTheServer') }, ...(props.choices?.series ?? []).map((value) => ({ value, label: value }))],
    hosting: [notSaid.value, ...named(props.choices?.hosting_types, 'hostingName')],
    editions: [notSaid.value, ...named(props.choices?.editions, 'editionName')],
}));

const needsLogin = computed(() => (automatic.value
    ? (props.account.signs_in_with ?? []).includes('auth_login')
    : draft.value.protocol !== 'json2'));

const problems = computed(() => [...new Set([...(props.account.protocol_problems ?? []), ...warned.value].map((problem) => {
    const [key, first, second] = problem.split(':');

    return t(`admin.odoo.protocol.problem.${key}`, { protocol: nameOf(first), series: second, typed: first, said: second }, problem);
}))]);

const answers = computed(() => props.account.protocol_answers ?? []);

const facts = computed(() => {
    const { account } = props;
    const edition = account.server?.edition_said;

    return [
        ['speaking', nameOf(account.protocol ?? 'json2')],
        ['detectedProtocol', account.detected_protocol
            ? nameOf(account.detected_protocol)
            : t(`admin.odoo.protocol.${account.protocol_detected_at ? 'noneAnswered' : 'neverProbed'}`)],
        ['detectedSeries', account.server?.series ?? t('admin.odoo.protocol.versionNotSaid')],
        ['configuredSeries', account.configured_series ?? t('admin.odoo.protocol.noneEntered')],
        ...(edition ? [['editionSaid', t(`admin.odoo.protocol.editionName.${edition}`, {}, edition)]] : []),
    ];
});

/** What it settled on, in one line: the protocol in force and the version the server says. */
const settled = computed(() => inOneLine([nameOf(props.account.protocol ?? 'json2'), props.account.server?.series], locale.value));

/** Save the choice and, where asked to, ask the server which version it is and what it answers. */
async function save(detect) {
    busy.value = true;
    errors.value = {};
    warned.value = [];

    try {
        const { protocol, ...rest } = draft.value;
        const { meta } = await admin.setOdooProtocol(props.account.id, {
            ...Object.fromEntries(Object.entries(rest).map(([key, value]) => [key, value === '' ? null : value])),
            // Automatic: nobody chose it, so it is not sent as somebody's choice.
            ...(automatic.value ? {} : { protocol }),
            detect,
        });

        warned.value = meta?.warnings ?? [];
        tell(meta ?? {});
        emit('saved');
    } catch (cause) {
        errors.value = cause instanceof ApiError && cause.errors
            ? Object.fromEntries(Object.entries(cause.errors).map(([key, messages]) => [key, messages[0]]))
            : { _: cause.message };
        // What the server has against this choice, where it said so.
        warned.value = Array.isArray(cause?.payload?.problems) ? cause.payload.problems : [];
    } finally {
        busy.value = false;
    }
}

/** An account that has to be tested again reads as degraded, which nobody should take for a new fault. */
function tell({ detection, must_be_tested_again: again }) {
    if (detection?.switched) return ui.toast(t('admin.odoo.protocol.switchedTo', { protocol: nameOf(detection.detected) }), 'success');
    if (detection && !detection.detected) return ui.toast(t('admin.odoo.protocol.noneLetIn'), 'warning');
    if (again) return ui.toast(t('admin.odoo.protocol.retestNeeded'), 'warning');

    return ui.toast(detection ? t('admin.odoo.protocol.answersIn', { protocol: nameOf(detection.detected) }) : t('app.saved'), 'success');
}
</script>

<template>
    <!-- It settles itself for nearly every account: folded, with what it settled on, and open where it needs somebody. -->
    <FoldedPart :label="t('admin.odoo.protocol.title')" :says="settled" :open="problems.length > 0 || Object.keys(errors).length > 0">
        <p class="muted muted--first">{{ t('admin.odoo.protocol.hint') }}</p>
        <AlertBanner v-if="problems.length" tone="warning" :title="t('admin.odoo.protocol.warning')">
            <ul class="problems">
                <li v-for="problem in problems" :key="problem">{{ problem }}</li>
            </ul>
        </AlertBanner>

        <dl class="facts">
            <div v-for="[key, value] in facts" :key="key">
                <dt>{{ t(`admin.odoo.protocol.${key}`) }}</dt>
                <dd>{{ value }}</dd>
            </div>
        </dl>
        <p v-if="account.server?.says" class="says">{{ saidIn(account.server.says, locale) }}</p>

        <form class="form" @submit.prevent="save(false)">
            <UiField :label="t('admin.odoo.protocol.mode')" for-id="odoo-protocol-mode">
                <UiSelect id="odoo-protocol-mode" v-model="draft.protocol_mode" :options="options.modes" :disabled="busy" />
            </UiField>
            <UiField v-if="!automatic" :label="t('admin.odoo.protocol.protocol')" :error="errors.protocol" for-id="odoo-protocol">
                <UiSelect id="odoo-protocol" v-model="draft.protocol" :options="options.protocols" :disabled="busy" />
            </UiField>
            <UiField :label="t('admin.odoo.protocol.series')" :error="errors.configured_series" for-id="odoo-protocol-series">
                <UiSelect id="odoo-protocol-series" v-model="draft.configured_series" :options="options.series" :disabled="busy" />
            </UiField>
            <UiField :label="t('admin.odoo.protocol.hosting')" for-id="odoo-protocol-hosting">
                <UiSelect id="odoo-protocol-hosting" v-model="draft.hosting_type" :options="options.hosting" :disabled="busy" />
            </UiField>
            <UiField :label="t('admin.odoo.protocol.edition')" for-id="odoo-protocol-edition">
                <UiSelect id="odoo-protocol-edition" v-model="draft.edition" :options="options.editions" :disabled="busy" />
            </UiField>
            <UiField
                class="login"
                :label="t('admin.odoo.protocol.login')"
                :hint="t('admin.odoo.protocol.loginHint')"
                :error="errors.auth_login"
                :required="needsLogin"
                for-id="odoo-protocol-login"
            >
                <UiInput id="odoo-protocol-login" v-model="draft.auth_login" autocomplete="off" :disabled="busy" :invalid="!!errors.auth_login" />
            </UiField>
            <div class="submit">
                <UiButton variant="primary" type="submit" :loading="busy">{{ t('app.save') }}</UiButton>
                <UiButton variant="ghost" :loading="busy" @click="save(true)">{{ t('admin.odoo.protocol.detect') }}</UiButton>
            </div>
        </form>

        <p v-if="errors._" class="error" role="alert">{{ errors._ }}</p>
        <p class="muted">{{ t('admin.odoo.protocol.retestHint') }}</p>

        <section v-if="answers.length" class="answers">
            <h3>{{ t('admin.odoo.protocol.answered', { when: formatDateTime(account.protocol_detected_at, locale) }) }}</h3>
            <dl>
                <div v-for="answer in answers" :key="answer.protocol">
                    <dt>
                        {{ nameOf(answer.protocol) }}
                        <StatusChip :tone="TONES[answer.state] ?? 'neutral'" :label="t(`admin.odoo.protocol.state.${answer.state}`, {}, answer.state)" />
                    </dt>
                    <dd>
                        {{ saidIn(answer.says, locale) }}
                        <span v-if="answer.fix" class="fix">{{ saidIn(answer.fix, locale) }}</span>
                    </dd>
                </div>
            </dl>
        </section>
    </FoldedPart>
</template>

<style scoped>
.problems { margin: 0; padding-inline-start: var(--space-4); }
/* Side by side, because a version entered under another one the server says is what has to be seen. */
.facts {
    display: grid;
    gap: var(--space-3) var(--space-5);
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    margin: 0;
}
.banner + .facts { margin-block-start: var(--space-4); }
.facts dt { margin: 0 0 var(--space-1); font-size: var(--type-1); color: var(--text-3); }
.facts dd { margin: 0; font-weight: 500; font-variant-numeric: tabular-nums; }
.says { margin: var(--space-2) 0 0; max-inline-size: 80ch; font-size: var(--type-1); color: var(--text-3); }
.form {
    display: grid;
    gap: var(--space-3);
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    align-items: start;
    margin-block-start: var(--space-4);
}
.login, .submit { grid-column: 1 / -1; }
.login { max-inline-size: 640px; }
.submit { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.error { margin: var(--space-2) 0 0; color: var(--danger-text); font-size: var(--type-1); }
.muted { margin: var(--space-3) 0 0; color: var(--text-3); font-size: var(--type-1); max-inline-size: 80ch; }
.muted--first { margin: 0 0 var(--space-4); }
.answers { margin-block-start: var(--space-4); }
.answers h3 { margin: 0; font-size: var(--type-1); font-weight: 500; }
.answers dl { margin: var(--space-1) 0 0; }
.answers dl > div {
    display: grid;
    gap: var(--space-1) var(--space-5);
    padding-block: var(--space-3);
    font-size: var(--type-1);
}
@media (min-width: 900px) {
    .answers dl > div { grid-template-columns: minmax(0, 1fr) minmax(0, 3fr); }
}
.answers dt { display: flex; align-items: center; gap: var(--space-2); font-weight: 500; }
.answers dd { margin: 0; color: var(--text-3); max-inline-size: 80ch; }
.fix { display: block; margin-block-start: var(--space-1); }
</style>
