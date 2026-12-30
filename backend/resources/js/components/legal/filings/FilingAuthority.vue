<script setup>
/*
 * What was handed to the authority and what it answered, whether this platform could hand it over
 * itself, and every version of the filing.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import RefusalNote from '../RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { filings as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { documentName, filingName, nextOf, standingOf, STATUS_TONES } from '../../../lib/filings.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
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
const moment = (value) => formatDateTime(value, locale.value);
const filed = computed(() => props.one.readiness.state === 'handed_in');
const prepares = computed(() => auth.can('tax.prepare_returns'));
const document = (id) => props.one.documents.find((row) => row.id === id);

/* ── Handed in, and answered ───────────────────────────────────────────────────────────── */

/** Nobody recorded what this platform heard by itself. */
const heardFrom = (row) => {
    if (row.outcome_source !== 'authority_evidence') return 'legal.filing.authorityPart.asTold';

    return row.outcome_recorded_by ? 'legal.filing.authorityPart.fromSystem' : 'legal.filing.authorityPart.fromSystemItself';
};

function answer(row) {
    if (!row.outcome) return [t(row.asking?.heard ? 'legal.filing.authorityPart.noDecision' : 'legal.filing.authorityPart.noAnswer'), ...asked(row.asking)];

    return [
        t(`legal.filing.authorityPart.answered.${row.outcome}`, { date: day(row.outcome_on) }),
        row.outcome_source === 'authority_evidence' && row.outcome_paper
            ? t('legal.filing.authorityPart.fromPaper', { paper: asWritten(said(row.outcome_paper, 'title') ?? t('legal.filing.paper.withheld')) })
            : t(heardFrom(row), { name: asWritten(row.outcome_recorded_by), date: day(row.outcome_recorded_at) }),
    ];
}

/**
 * What came of asking the authority's own system, for one that was sent from here. An answer nobody
 * could take for a decision is shown as it came, for whoever reads it to say what it means.
 */
function asked(asking) {
    if (!asking) return [];
    const { asked_at: last, asked_by: by, ask_again_at: next, heard } = asking;

    return [
        last && t(by ? 'legal.filing.authorityPart.asking.by' : 'legal.filing.authorityPart.asking.byItself', { when: moment(last), name: asWritten(by), came: said(asking, 'came_to_label') }),
        heard && t(heard.said ? 'legal.filing.authorityPart.asking.heard' : 'legal.filing.authorityPart.asking.heardNothing', { when: moment(heard.at), said: asWritten(heard.said) }),
        heard?.dated && t('legal.filing.authorityPart.asking.dated', { date: asWritten(heard.dated) }),
        heard?.reason && t('legal.filing.authorityPart.asking.because', { reason: asWritten(heard.reason) }),
        ...(heard?.not_recorded_because ?? []).map((why) => ({ text: said(why, 'message'), tone: 'danger' })),
        next && t(last ? 'legal.filing.authorityPart.asking.again' : 'legal.filing.authorityPart.asking.first', { when: moment(next) }),
    ];
}

/** How it stands with the authority: what it decided, that it said something to be read, or nothing. */
function standing(row) {
    if (row.outcome) return { state: t(`legal.filing.authorityPart.outcome.${row.outcome}`), tone: STATUS_TONES[row.outcome] };

    return row.asking?.heard
        ? { state: t('legal.filing.authorityPart.outcome.unread'), tone: 'warning' }
        : { state: t('legal.filing.authorityPart.outcome.waiting'), tone: 'neutral' };
}

const handedIn = computed(() => props.one.submissions.map((row) => {
    const made = document(row.document_id);

    return {
        key: row.id,
        row,
        name: t('legal.filing.authorityPart.handedIn', { date: day(row.submitted_on) }),
        about: [
            t(row.channel === 'connector' ? 'legal.filing.authorityPart.sentBy' : 'legal.filing.authorityPart.by', { name: asWritten(row.submitted_by) }),
            made && t('legal.filing.authorityPart.what', { document: documentName(made, { t, locale: locale.value }) }),
            row.nothing_to_show && t('legal.filing.authorityPart.hadNeither'),
            row.reference ? t('legal.filing.authorityPart.under', { reference: asWritten(row.reference) }) : !row.nothing_to_show && t('legal.filing.authorityPart.noReference'),
            row.receipt ? t('legal.filing.authorityPart.receipt', { paper: asWritten(said(row.receipt, 'title') ?? t('legal.filing.paper.withheld')) }) : !row.nothing_to_show && t('legal.filing.authorityPart.noReceipt'),
            row.note && asWritten(row.note),
            ...answer(row),
        ],
        quote: row.outcome_reason,
        ...standing(row),
    };
}));

const { busy: isAsking, refusals: notHeard, run: ask } = useAct();
/** Why asking came to nothing, where the filing does not say it itself. */
const alsoRefused = (row) => notHeard.value.filter((reason) => !row.asking?.heard?.not_recorded_because.some((why) => said(why, 'message') === reason));

/** That it was asked is written on the filing whatever came of it, so it is read again either way. */
async function askAbout(row) {
    await ask(() => api.check(row.id));
    emit('changed');
}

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
    about: filingName(props.one, locale.value),
    action: t('legal.filing.versions.amend'),
    body: t('legal.filing.versions.amendBody'),
    said: t('legal.filing.versions.said'),
    fields: [{ key: 'reason', type: 'long', label: t('legal.filing.versions.why'), required: true }],
    send: ({ reason }) => api.amend(props.one.id, reason),
    after: ({ data }) => router.push({ name: 'legal.filing', params: { filing: data.id } }),
});
</script>

<template>
  <Sheet :title="t('legal.filing.authorityPart.title')">
    <template v-if="one.may.record_submission && nextOf(one) !== 'handIn'" #acts><UiButton variant="secondary" size="sm" @click="emit('paper', 'handIn')">{{ t('legal.filing.authorityPart.handIn') }}</UiButton></template>
    <SheetPart>
    <NothingYet v-if="handedIn.length === 0" :text="t(nothingYet)" />
    <RowList bare v-else :rows="handedIn">
      <template #within="{ row: { row } }"><RefusalNote v-if="!row.outcome" class="refused" :reasons="alsoRefused(row)" /></template>
      <template #acts="{ row: { row } }">
        <UiButton v-if="row.asking?.may_ask" variant="secondary" size="sm" :loading="isAsking" @click="askAbout(row)">{{ t('legal.filing.authorityPart.asking.ask') }}</UiButton>
        <UiButton v-if="prepares && !row.receipt" variant="secondary" size="sm" @click="emit('paper', 'receipt', row)">{{ t('legal.filing.authorityPart.addReceipt') }}</UiButton>
        <UiButton v-if="one.may.record_outcome && !row.outcome && nextOf(one) !== 'outcome'" variant="secondary" size="sm" @click="emit('paper', 'outcome', row)">{{ t('legal.filing.authorityPart.outcome.record') }}</UiButton>
      </template>
    </RowList>
    </SheetPart>
  </Sheet>

  <Sheet v-if="!filed" :title="t('legal.filing.sending.title')">
    <SheetPart>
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
    </SheetPart>
  </Sheet>

  <Sheet v-if="versions.length > 1 || one.may.amend" :title="t('legal.filing.versions.title')">
    <template v-if="one.may.amend" #acts><UiButton variant="secondary" size="sm" @click="dialog.ask(amend)">{{ t('legal.filing.versions.amend') }}</UiButton></template>
    <SheetPart>
    <RowList bare :rows="versions" />
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.refused { max-width: 46rem; margin-block-start: var(--space-2); }
.sending__say { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.sending__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
</style>
