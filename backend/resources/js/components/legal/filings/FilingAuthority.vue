<script setup>
/*
 * What was handed to the authority and what it answered, whether this platform could hand it over
 * itself, and every version of the filing.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { filings as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatName, nextOf, standingOf, STATUS_TONES } from '../../../lib/filings.js';
import { formatDate } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});
/** `paper` opens a form that may take the authority's own paper. `changed` says to read it again. */
const emit = defineEmits(['paper', 'changed']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();

const said = (row, key) => inLocale(row, key, locale.value);
const day = (value) => formatDate(value, locale.value);
const filed = computed(() => props.one.readiness.state === 'handed_in');
const prepares = computed(() => auth.can('tax.prepare_returns'));
const document = (id) => props.one.documents.find((row) => row.id === id);

/* ── Handed in, and answered ───────────────────────────────────────────────────────────── */

function answer(row) {
    if (!row.outcome) return [t('legal.filing.authorityPart.noAnswer')];

    return [
        t(`legal.filing.authorityPart.answered.${row.outcome}`, { date: day(row.outcome_on) }),
        row.outcome_source === 'authority_evidence' && row.outcome_paper
            ? t('legal.filing.authorityPart.fromPaper', { paper: asWritten(said(row.outcome_paper, 'title') ?? t('legal.filing.paper.withheld')) })
            : t(row.outcome_source === 'authority_evidence' ? 'legal.filing.authorityPart.fromSystem' : 'legal.filing.authorityPart.asTold', { name: asWritten(row.outcome_recorded_by), date: day(row.outcome_recorded_at) }),
    ];
}

const handedIn = computed(() => props.one.submissions.map((row) => {
    const made = document(row.document_id);

    return {
        key: row.id,
        row,
        name: t('legal.filing.authorityPart.handedIn', { date: day(row.submitted_on) }),
        about: [
            t(row.channel === 'connector' ? 'legal.filing.authorityPart.sentBy' : 'legal.filing.authorityPart.by', { name: asWritten(row.submitted_by) }),
            made && t('legal.filing.authorityPart.what', { format: formatName(made.format), language: t(`legal.filing.documents.in.${made.language}`) }),
            row.nothing_to_show && t('legal.filing.authorityPart.hadNeither'),
            row.reference ? t('legal.filing.authorityPart.under', { reference: asWritten(row.reference) }) : !row.nothing_to_show && t('legal.filing.authorityPart.noReference'),
            row.receipt ? t('legal.filing.authorityPart.receipt', { paper: asWritten(said(row.receipt, 'title') ?? t('legal.filing.paper.withheld')) }) : !row.nothing_to_show && t('legal.filing.authorityPart.noReceipt'),
            row.note && asWritten(row.note),
            ...answer(row),
        ],
        quote: row.outcome_reason,
        state: row.outcome ? t(`legal.filing.authorityPart.outcome.${row.outcome}`) : t('legal.filing.authorityPart.outcome.waiting'),
        tone: STATUS_TONES[row.outcome] ?? 'neutral',
    };
}));

/** What stands where the submissions would be. An approval can fall before anybody hands it in. */
const nothingYet = computed(() => `legal.filing.authorityPart.${{ approved: 'notYet', invalidated: 'fallen' }[standingOf(props.one)] ?? 'none'}`);

/* ── Sending it from here ──────────────────────────────────────────────────────────────── */

const gate = useCompanyResource((signal) => api.sending(props.one.id, signal), () => [props.one.id, props.one.status]);
const missing = computed(() => (gate.data.value?.data?.missing ?? []));
const approves = computed(() => !props.one.register && auth.can('tax.approve_returns'));
/** Everything but the approval that sending needs of its own is in place. */
const askable = computed(() => approves.value && missing.value.length > 0 && missing.value.every(({ code }) => code === 'sending_not_approved'));
/** It leaves this platform, which takes the permission for that as well as the one for returns. */
const sendable = computed(() => approves.value && auth.can('legal.approve_actions') && missing.value.length === 0);
const { busy, refusals, run } = useAct();

async function act(send) {
    if (await run(send)) emit('changed');
}

/* ── Versions ──────────────────────────────────────────────────────────────────────────── */

const versions = computed(() => [...props.one.versions].reverse().map((row) => ({
    key: row.id,
    name: t('legal.filing.versionOf', { n: row.version }),
    to: row.id === props.one.id ? null : { name: 'legal.filing', params: { filing: row.id } },
    about: [
        t(row.version === 1 ? 'legal.filing.versions.original' : 'legal.filing.versions.opened', { date: day(row.opened_at) }),
        row.id === props.one.id && t('legal.filing.versions.this'),
    ],
    quote: row.reason,
    state: said(row, 'status_label'),
    tone: STATUS_TONES[row.status],
})));

const amend = () => ({
    title: t('legal.filing.versions.amend'),
    action: t('legal.filing.versions.amend'),
    body: t('legal.filing.versions.amendBody'),
    said: t('legal.filing.versions.said'),
    fields: [{ key: 'reason', type: 'long', label: t('legal.filing.versions.why'), required: true }],
    send: ({ reason }) => api.amend(props.one.id, reason),
    after: ({ data }) => router.push({ name: 'legal.filing', params: { filing: data.id } }),
});
</script>

<template>
  <PageSection :title="t('legal.filing.authorityPart.title')">
    <template v-if="one.may.record_submission && nextOf(one) !== 'handIn'" #actions><UiButton variant="secondary" size="sm" @click="emit('paper', 'handIn')">{{ t('legal.filing.authorityPart.handIn') }}</UiButton></template>
    <NothingYet v-if="handedIn.length === 0" :text="t(nothingYet)" />
    <RowList v-else :rows="handedIn">
      <template #acts="{ row: { row } }">
        <UiButton v-if="prepares && !row.receipt" variant="secondary" size="sm" @click="emit('paper', 'receipt', row)">{{ t('legal.filing.authorityPart.addReceipt') }}</UiButton>
        <UiButton v-if="one.may.record_outcome && !row.outcome && nextOf(one) !== 'outcome'" variant="secondary" size="sm" @click="emit('paper', 'outcome', row)">{{ t('legal.filing.authorityPart.outcome.record') }}</UiButton>
      </template>
    </RowList>
  </PageSection>

  <PageSection v-if="!filed" :title="t('legal.filing.sending.title')">
    <ResourceState :resource="gate" :rows="1">
      <div class="sending">
        <p class="sending__say">{{ t(missing.length > 0 ? 'legal.filing.sending.not' : 'legal.filing.sending.ready') }}</p>
        <ListNotes :notes="missing.map((row) => said(row, 'message'))" />
        <RefusalNote :reasons="refusals" />
        <div v-if="askable || sendable" class="sending__acts">
          <UiButton v-if="askable" variant="secondary" :loading="busy" @click="act(() => api.askToSend(one.id))">{{ t('legal.filing.sending.ask') }}</UiButton>
          <UiButton v-else variant="primary" :loading="busy" @click="act(() => api.send(one.id))">{{ t('legal.filing.sending.send') }}</UiButton>
        </div>
      </div>
    </ResourceState>
  </PageSection>

  <PageSection v-if="versions.length > 1 || one.may.amend" :title="t('legal.filing.versions.title')">
    <template v-if="one.may.amend" #actions><UiButton variant="secondary" size="sm" @click="dialog.ask(amend)">{{ t('legal.filing.versions.amend') }}</UiButton></template>
    <RowList :rows="versions" />
  </PageSection>
</template>

<style scoped>
.sending { padding: 14px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.sending__say { margin: 0; font-size: 14px; line-height: 1.7; color: var(--text); }
.sending__acts { display: flex; flex-wrap: wrap; gap: 8px; margin-block-start: 12px; }
</style>
