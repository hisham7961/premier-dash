<script setup>
/*
 * An Odoo inside the company's own network, for the account being looked at.
 *
 * Closed until four acts in a row opened it, and each names who did it. Only the settings file of the
 * server allows any of it: the page names the two settings and has no switch for them. "Close now"
 * asks for neither a password nor a code, so that nothing stands between seeing something wrong and ending it.
 */
import { computed, ref, watch } from 'vue';
import * as endpoints from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useAsk } from '../../composables/useAsk.js';
import { useStrongAct } from '../../composables/useStrongAct.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { linesOf, refusalsOf } from '../../lib/refusals.js';
import AlertBanner from '../AlertBanner.vue';
import StateBlock from '../StateBlock.vue';
import AskOnce from '../legal/AskOnce.vue';
import FoldedPart from '../legal/FoldedPart.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiTextArea from '../UiTextArea.vue';

const props = defineProps({ connectionId: { type: Number, required: true }, name: { type: String, required: true } });
const emit = defineEmits(['changed']);

const { admin } = endpoints;
const { t, locale } = useI18n();
const strongly = useStrongAct();
const said = (key, values) => t(`admin.odoo.inside.${key}`, values);
const at = (moment) => (moment ? formatDateTime(moment, locale.value) : '');

const panel = useResource((signal) => admin.odooPrivate(props.connectionId, { signal }));
const now = computed(() => panel.data.value?.data ?? null);
const request = computed(() => now.value?.request ?? null);
const state = computed(() => request.value?.state ?? 'none');
const ended = computed(() => ['none', 'closed', 'expired'].includes(state.value));
const isOpen = computed(() => state.value === 'open' && now.value.server.allows);

const busy = ref(null);
const { asked, ask: askOnce, answer } = useAsk();
const problems = ref([]);
const asking = ref(false);
const form = ref(null);
const lines = ref({});

watch(() => props.connectionId, () => {
    asking.value = false;
    problems.value = [];
    panel.load();
}, { immediate: true });

const steps = computed(() => {
    const one = request.value;
    if (!one || ended.value) return [];

    return ['requested', 'approved', 'tested', 'opened'].map((step) => {
        const done = one[step]?.at && (step !== 'tested' || one.tested.passed);

        return {
            step,
            done: Boolean(done),
            who: one[step]?.at ? said('by', { name: one[step].by ? asWritten(one[step].by) : said('somebody'), when: at(one[step].at) }) : null,
            note: step === 'tested' && one.tested?.at ? inLocale(one.tested, 'said', locale.value) : null,
            fix: step === 'tested' && one.tested?.at && !one.tested.passed ? inLocale(one.tested, 'fix', locale.value) : null,
        };
    });
});

function startAsking() {
    const last = request.value;
    form.value = {
        addresses: (now.value.account.leads_to.length > 0 ? now.value.account.leads_to : last?.addresses ?? []).join('\n'),
        certificate: '',
        reason: '',
        expires: '',
    };
    lines.value = {};
    problems.value = [];
    asking.value = true;
}

async function act(what, send, { strong = true } = {}) {
    if (busy.value) return false;
    busy.value = what;
    problems.value = [];

    try {
        panel.data.value = await (strong ? strongly(send) : send());
        emit('changed');

        return true;
    } catch (cause) {
        problems.value = refusalsOf(cause, t, locale.value);
        lines.value = cause?.errors ? linesOf(cause) : {};

        return false;
    } finally {
        busy.value = null;
    }
}

async function ask() {
    const { addresses, certificate, reason, expires } = form.value;
    const sent = {
        host: now.value.account.host,
        addresses: addresses.split(/[\s,]+/).filter(Boolean),
        certificate: certificate.trim() || null,
        reason: reason.trim(),
        expires_at: expires || null,
    };

    if (await act('ask', () => admin.askOdooPrivate(props.connectionId, sent))) asking.value = false;
}

const seen = () => ({ request: request.value.id });
const approve = () => act('approve', () => admin.approveOdooPrivate(props.connectionId, seen()));
const test = () => act('test', () => admin.testOdooPrivate(props.connectionId, seen()), { strong: false });
const open = () => act('open', () => admin.openOdooPrivate(props.connectionId, seen()));

async function close() {
    const [question, action] = isOpen.value ? ['closeConfirm', 'close'] : ['withdrawConfirm', 'withdraw'];
    if (!await askOnce({ title: said(action), body: said(question, { name: props.name }), action: said(action), danger: isOpen.value })) return;
    act('close', () => admin.closeOdooPrivate(props.connectionId), { strong: false });
}
</script>

<template>
    <!-- Folded where nothing inside the network was ever asked for, which is so for nearly every account. -->
    <FoldedPart id="odoo-inside" :label="said('title')" :says="now ? said(`state.${isOpen || state !== 'open' ? state : 'closed'}`) : ''" :open="!ended || problems.length > 0">
        <p class="t-body-sm inside__quiet">{{ said('hint') }}</p>

        <StateBlock v-if="!now && panel.state.value === 'loading'" state="loading" :rows="2" />
        <StateBlock v-else-if="!now" :state="panel.state.value === 'idle' ? 'loading' : panel.state.value" @retry="panel.load()" />

        <template v-else>
            <AlertBanner v-if="problems.length" tone="danger" :title="said('notDone')" :body="problems.join(' ')" />

            <template v-if="!now.server.allows">
                <p class="t-body-sm">{{ said('serverOff') }}</p>
                <p class="t-body-sm inside__quiet">
                    {{ said('serverSettings') }}
                    <code v-for="one in now.server.settings" :key="one" dir="ltr">{{ one }}</code>
                </p>
            </template>
            <p v-else-if="ended && !asking" class="t-body-sm">
                {{ said(now.account.is_inside ? 'closedInside' : 'closedPublic', { host: now.account.host ?? '' }) }}
            </p>

            <ul v-if="now.server.refused_ranges.length" class="inside__ranges">
                <li v-for="one in now.server.refused_ranges" :key="one.range" class="t-body-sm">
                    <bdi dir="ltr">{{ one.range }}</bdi>: {{ inLocale(one, 'said', locale) }}
                </li>
            </ul>

            <template v-if="request && !ended">
                <dl class="inside__facts">
                    <div><dt>{{ said('address') }}</dt><dd><bdi dir="ltr">{{ request.host }}:{{ request.port }}</bdi></dd></div>
                    <div><dt>{{ said('leadsTo') }}</dt><dd><bdi v-for="one in request.addresses" :key="one" dir="ltr">{{ one }}</bdi></dd></div>
                    <div>
                        <dt>{{ said('trusts') }}</dt>
                        <dd>{{ said(`certificate.${(request.certificate ?? 'public') === 'public' ? 'none' : request.certificate}`) }}</dd>
                    </div>
                    <div v-if="request.expires_at"><dt>{{ said('ends') }}</dt><dd>{{ formatDate(request.expires_at, locale) }}</dd></div>
                    <div><dt>{{ said('reason') }}</dt><dd dir="auto">{{ request.reason }}</dd></div>
                </dl>

                <ol class="inside__steps">
                    <li v-for="one in steps" :key="one.step" :class="{ 'is-done': one.done }">
                        <span class="t-label">{{ said(`step.${one.step}`) }}</span>
                        <span v-if="one.who" class="t-body-sm inside__quiet">{{ one.who }}</span>
                        <span v-else class="t-body-sm inside__quiet">{{ said('notYet') }}</span>
                        <span v-if="one.note" class="t-body-sm">{{ one.note }}</span>
                        <span v-if="one.fix" class="t-body-sm">{{ one.fix }}</span>
                    </li>
                </ol>

                <p v-if="request.tested?.certificate_until" class="t-body-sm inside__quiet">
                    {{ said('certificateUntil', { when: formatDate(request.tested.certificate_until, locale) }) }}
                </p>
                <p v-if="request.tested?.passed && !request.tested.counts && state !== 'open'" class="t-body-sm">{{ said('testRanOut') }}</p>
                <p v-if="request.one_person_decided" class="t-body-sm">{{ said('onePerson') }}</p>
                <p v-if="now.waits_for_somebody_else" class="t-body-sm">{{ said('waits') }}</p>
                <p v-if="isOpen" class="t-body-sm inside__quiet">{{ said('afterClosing') }}</p>
            </template>

            <p v-else-if="request?.closed?.at" class="t-body-sm inside__quiet">
                {{ said('closedBy', { name: request.closed.by ? asWritten(request.closed.by) : said('somebody'), when: at(request.closed.at) }) }}
            </p>

            <form v-if="asking" class="inside__form" novalidate @submit.prevent="ask">
                <UiField :label="said('leadsTo')" :hint="said('addressesHint', { host: now.account.host ?? '' })" for-id="inside-addresses" :error="lines.addresses ?? lines['addresses.0']" required>
                    <UiTextArea id="inside-addresses" v-model="form.addresses" :rows="2" dir="ltr" />
                </UiField>
                <UiField :label="said('certificateField')" :hint="said('certificateHint')" for-id="inside-certificate" :error="lines.certificate">
                    <UiTextArea id="inside-certificate" v-model="form.certificate" :rows="4" dir="ltr" />
                </UiField>
                <UiField :label="said('reason')" for-id="inside-reason" :error="lines.reason" required>
                    <UiInput id="inside-reason" v-model="form.reason" />
                </UiField>
                <UiField :label="said('endsField')" for-id="inside-ends" :error="lines.expires_at">
                    <UiInput id="inside-ends" v-model="form.expires" type="date" />
                </UiField>
                <div class="inside__acts">
                    <UiButton type="submit" variant="primary" :loading="busy === 'ask'">{{ said('askGo') }}</UiButton>
                    <UiButton variant="ghost" :disabled="busy !== null" @click="asking = false">{{ t('app.cancel') }}</UiButton>
                </div>
            </form>

            <div v-else class="inside__acts">
                <UiButton v-if="now.may.approve" variant="primary" :loading="busy === 'approve'" :disabled="busy !== null" @click="approve">{{ said('approve') }}</UiButton>
                <UiButton v-if="now.may.open" variant="primary" :loading="busy === 'open'" :disabled="busy !== null" @click="open">{{ said('open') }}</UiButton>
                <UiButton v-if="now.may.test" :loading="busy === 'test'" :disabled="busy !== null" @click="test">{{ said('test') }}</UiButton>
                <UiButton v-if="now.may.ask && (ended ? now.account.is_inside : state !== 'requested')" :disabled="busy !== null" @click="startAsking">{{ said(ended ? 'ask' : 'askAgain') }}</UiButton>
                <UiButton v-if="now.may.close" :variant="isOpen ? 'danger' : 'ghost'" :loading="busy === 'close'" @click="close">{{ said(isOpen ? 'close' : 'withdraw') }}</UiButton>
            </div>
        </template>
        <AskOnce :asked="asked" @answer="answer" />
    </FoldedPart>
</template>

<style scoped>
.inside__quiet { color: var(--text-3); }
.inside__quiet code { display: inline-block; max-inline-size: 100%; margin-inline-end: var(--space-2); overflow-wrap: anywhere; }
.inside__ranges { margin: var(--space-2) 0 0; padding-inline-start: var(--space-4); }
.inside__facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-3) var(--space-4); margin: var(--space-4) 0 0; }
.inside__facts dt { color: var(--text-3); font-size: var(--type-0); }
.inside__facts dd { margin: 0; overflow-wrap: anywhere; }
.inside__facts bdi { display: block; width: fit-content; }
.inside__steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: var(--space-3) var(--space-4); margin: var(--space-4) 0 0; padding: 0; list-style-position: inside; }
.inside__steps li { color: var(--text-3); }
.inside__steps li.is-done { color: var(--text); }
.inside__steps span:not(.t-label) { display: block; margin-block-start: var(--space-1); }
.inside__form { display: grid; gap: var(--space-3); max-width: 640px; }
.inside__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.inside__acts:empty { display: none; }
p { margin: var(--space-2) 0 0; }
p:first-child { margin-block-start: 0; }
</style>
