<script setup>
/*
 * What has to be done outside for one entity: what somebody approved and nobody has done yet, what was
 * done and the paper that shows it, and what was tried from here and stopped.
 *
 * Nothing leaves from this page. A person pays, signs or goes to the office, and writes down that they
 * did against the approval they had for it. `?attempt=` and `?outcome=` mark a line, which is where the
 * trail of a record leads.
 */
import { computed, ref } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import ActForm from '../../components/legal/ActForm.vue';
import ApprovalTabs from '../../components/legal/approvals/ApprovalTabs.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import WorkOn from '../../components/legal/work/WorkOn.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legalOutside as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { counted, said } from '../../lib/legalDuty.js';
import { ALLOWED_TONES, askBody, askFields } from '../../lib/legalOutside.js';
import { useAct } from '../../composables/useAct.js';
import { useChoices } from '../../composables/useChoices.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useNamedRow } from '../../composables/useNamedRow.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const { entity, entityId } = useLegalEntity();
const { paper } = useChoices();

const outside = useEntityResource((entity, signal) => api.read(entity, signal));
const lists = computed(() => outside.data.value?.data ?? { allowed: [], done: [], tried: [] });
const meta = computed(() => outside.data.value?.meta ?? { operations: [], more: {}, not_named: {} });

const words = (key, values) => t(`legal.outside.${key}`, values);
const day = (at) => formatDate(at, locale.value);

/** `Pay: Annual licence fee`, or the act alone where nothing on file says what it is about. */
function nameOf({ operation, about }) {
    const title = about === null ? null : inLocale(about, 'title', locale.value) ?? said(about.kind, locale.value);

    return title === null ? said(operation, locale.value) : words('named', { what: said(operation, locale.value), of: asWritten(title) });
}

/** What a list leaves out, in a line each. */
const notesOf = (list) => [
    meta.value.more[list] && words('newest', { n: meta.value.shown }),
    meta.value.not_named[list] > 0 && tn('legal.outside.withheld', meta.value.not_named[list]),
].filter(Boolean);

/* ── What is approved and waits to be done ─────────────────────────────────────────────── */

const inState = (code) => lists.value.allowed.filter(({ state }) => state.code === code).length;
/** With nothing approved to be done, what waits for somebody's word leads, and the nought stands among the others. */
const leads = computed(() => (inState('allowed') === 0 && inState('waiting') > 0 ? 'waiting' : 'allowed'));
const lead = computed(() => counted(inState(leads.value)));
/** What stands on either side of it, nought too: still waiting for somebody's word, run out before it was done, done. Of a cut list nobody knows how many. */
const facts = computed(() => [
    leads.value === 'waiting' ? ['allowed', inState('allowed')] : ['waiting', inState('waiting')], ['expired', inState('expired'), inState('expired') > 0 ? 'warning' : null], ['done', meta.value.more.done ? null : lists.value.done.length],
].filter(([, n]) => n !== null).map(([key, n, tone]) => ({ key, label: key === 'allowed' ? words('lead') : words(`stands.${key}`), metric: counted(n), kind: 'count', tone })));
const leadNotes = computed(() => [
    // The figure counts what this reader may open, so what it leaves out is said beside it.
    ...notesOf('allowed'),
    !isConnected.value && words('nothingLeaves'),
].filter(Boolean));

const allowed = computed(() => lists.value.allowed.map((row) => ({
    ...row,
    key: row.id,
    name: nameOf(row),
    to: row.to,
    about: [
        row.asked_by && words('askedBy', { name: asWritten(row.asked_by.name), date: day(row.asked_at) }),
        row.decided_by && words('approvedBy', { name: asWritten(row.decided_by.name), date: day(row.decided_at) }),
        row.state.code === 'allowed' && row.expires_at && words('goodUntil', { date: day(row.expires_at) }),
        row.state.code === 'expired' && words('ranOut', { date: day(row.expires_at) }),
    ],
    operationKey: row.operation.code,
    state: said(row.state, locale.value),
    tone: ALLOWED_TONES[row.state.code],
    isUsable: row.state.code === 'allowed',
})));

/** An act somebody connected can be carried out from here. As shipped nothing is, and no button says so. */
const canBeDoneHere = (row) => row.isUsable && meta.value.may_try && meta.value.operations.some((one) => one.key === row.operationKey && one.connected);

/* ── What was done, and what was tried ─────────────────────────────────────────────────── */

const outcome = useNamedRow('outcome', () => lists.value.done.map(({ id }) => `outcome:${id}`));
const attempt = useNamedRow('attempt', () => lists.value.tried.map(({ id }) => `attempt:${id}`));

/** Nothing was ever asked for: no nought is counted, and the page begins with the first request. */
const isNothing = computed(() => ['allowed', 'done', 'tried'].every((one) => (lists.value[one] ?? []).length === 0) && [lead.value, ...facts.value.map(({ metric }) => metric)].every((metric) => Number(metric?.value ?? 0) === 0));
const done = computed(() => lists.value.done.map((row) => ({
    key: row.id,
    id: `outcome:${row.id}`,
    marked: outcome.named.value === `outcome:${row.id}`,
    name: nameOf(row),
    to: row.about?.to,
    about: [
        words('doneOn', { date: day(row.done_on) }),
        row.recorded_by && words('recordedBy', { name: asWritten(row.recorded_by.name) }),
        row.reference ? words('number', { n: asWritten(row.reference) }) : row.reference_withheld && words('numberWithheld'),
        row.evidence === null && words('paperWithheld'),
    ],
    evidence: row.evidence,
    approval: row.approval,
})));

const tried = computed(() => lists.value.tried.map((row) => ({
    key: row.id,
    id: `attempt:${row.id}`,
    marked: attempt.named.value === `attempt:${row.id}`,
    name: nameOf(row),
    to: row.about?.to,
    about: [
        `${said(row.state, locale.value)}.`,
        words('triedBy', { name: row.by ? asWritten(row.by.name) : said(row.made_by, locale.value), when: formatDateTime(row.at, locale.value) }),
        ...row.reasons.map((reason) => said(reason, locale.value)),
    ],
    approval: row.approval,
    work: row.work,
})));

/* ── The acts themselves ───────────────────────────────────────────────────────────────── */

const ASKED_ELSEWHERE = { send_a_letter: 'onLetter', submit_a_filing: 'onFiling' };
const isConnected = computed(() => meta.value.operations.some((one) => one.connected));
const acts = computed(() => meta.value.operations.map((one) => ({
    key: one.key,
    name: inLocale(one, 'label', locale.value),
    about: [inLocale(one, 'about', locale.value), ASKED_ELSEWHERE[one.key] && words(ASKED_ELSEWHERE[one.key])],
    state: (one.never_done_here && words('never')) || (one.connected && words('connected')) || null,
    tone: one.connected ? 'info' : 'neutral',
})));

/* ── Asking, and writing down that it was done ─────────────────────────────────────────── */

const asking = ref(false);
/** The approval a deed is being written down against, and the one that is to be carried out from here. */
const recording = ref(null);
const doing = ref(null);
const { busy, refusals, run, forget } = useAct();

const search = async (kind, typed) => (await api.records(entityId.value, { kind, q: typed })).data
    .map((row) => ({ value: row.id, label: inLocale(row, 'title', locale.value) }));
const askFor = computed(() => askFields({ operations: meta.value.operations, search, currency: entity.value?.functional_currency ?? '' }, { t, locale: locale.value }));
const recordFields = computed(() => [
    paper(entityId.value, { key: 'evidence_document_id', label: words('paper'), hint: words('paperHint'), required: true, wide: true }),
    { key: 'done_on', type: 'date', label: words('on'), required: true },
    { key: 'reference', type: 'text', label: words('reference') },
]);

async function carryOut() {
    if (!await run(() => api.attempt(entityId.value, { operation: doing.value.operationKey, approval_id: doing.value.key }))) return;
    useUiStore().toast(words('handedOver'), 'success');
    doing.value = null;
    outside.load();
}
</script>

<template>
  <LegalPage :title="words('title')" :subtitle="words('subtitle')" entity>
    <ApprovalTabs />
    <ResourceState :resource="outside">
      <template #coming="{ state, closed, again }"><PageComing style="--coming-lead: 230px" :state="state" :told="closed" form="plain" :rows="[200, 236]" @retry="again" /></template>
      <StateBlock v-if="isNothing" state="empty" leads :title="words('openNone')" :body="words('openNoneBody')" :retryable="false">
        <UiButton v-if="meta.may_ask" variant="primary" @click="asking = true">{{ words('ask') }}</UiButton>
      </StateBlock>
      <LeadArea v-else :label="leads === 'waiting' ? words('stands.waiting') : words('lead')" :metric="lead" kind="count" :facts="facts">
        <template v-if="meta.may_ask" #acts><UiButton variant="primary" @click="asking = true">{{ words('ask') }}</UiButton></template>
        <template v-if="leadNotes.length > 0" #change><ul class="leaves"><li v-for="note in leadNotes" :key="note">{{ isolateFigures(note) }}</li></ul></template>
      </LeadArea>

      <Sheet>
        <SheetPart v-if="!isNothing" :title="words('open')" :level="2">
          <StateBlock v-if="allowed.length === 0" state="empty" :title="words('openNone')" :body="words('openNoneBody')" :retryable="false" />
          <RowList v-else :rows="allowed" bare>
            <template #acts="{ row }">
              <UiButton v-if="canBeDoneHere(row)" size="sm" variant="ghost" :aria-label="words('doItOf', { what: row.name })" @click="forget(); doing = row">{{ words('doIt') }}</UiButton>
              <UiButton v-if="row.may_record" size="sm" variant="secondary" :aria-label="words('recordOf', { what: row.name })" @click="recording = row">{{ words('record') }}</UiButton>
            </template>
          </RowList>
        </SheetPart>

        <SheetPart v-if="done.length > 0 || notesOf('done').length > 0" :title="words('done')" :level="2">
          <RowList v-if="done.length > 0" :rows="done" bare>
            <template #within="{ row }">
              <p class="links">
                <router-link v-if="row.evidence?.to" :to="row.evidence.to">{{ isolateFigures(words('shownBy', { paper: asWritten(inLocale(row.evidence, 'title', locale)) })) }}</router-link>
                <router-link v-if="row.approval" :to="row.approval.to">{{ words('openRequest') }}</router-link>
              </p>
            </template>
          </RowList>
          <ListNotes :notes="notesOf('done')" />
        </SheetPart>

        <SheetPart v-if="tried.length > 0 || notesOf('tried').length > 0" :title="words('tried')" :note="words('triedBody')" :level="2">
          <RowList v-if="tried.length > 0" :rows="tried" bare>
            <template #within="{ row }">
              <p v-if="row.approval" class="links"><router-link :to="row.approval.to">{{ words('openRequest') }}</router-link></p>
              <WorkOn v-if="row.work" :work="[row.work]" @changed="outside.load()" />
            </template>
          </RowList>
          <ListNotes :notes="notesOf('tried')" />
        </SheetPart>

        <SheetPart :title="words('acts')" :note="isConnected ? null : words('notConnected')" :level="2" :beside="!isNothing"><div class="reach"><RowList :rows="acts" bare /></div></SheetPart>
      </Sheet>
    </ResourceState>

    <ActForm
      :open="asking"
      :title="words('ask')"
      :action="words('ask')"
      :body="words('askBody')"
      size="lg"
      :fields="askFor"
      :send="(body) => api.ask(entityId, askBody(body))"
      :said="words('asked')"
      @close="asking = false"
      @done="outside.load()"
    />
    <ActForm
      :open="recording !== null"
      :title="words('recordTitle')"
      :action="words('record')"
      :body="words('recordBody')"
      :fields="recordFields"
      :send="(body) => api.record(entityId, { ...body, approval_id: recording.key })"
      :said="words('recorded')"
      @close="recording = null"
      @done="outside.load()"
    >
      <p class="subject">{{ isolateFigures(recording?.name ?? '') }}</p>
    </ActForm>
    <ActDialog
      :open="doing !== null"
      :title="words('doItTitle')"
      :action="words('doIt')"
      :body="words('doItBody')"
      size="sm"
      :busy="busy"
      :refusals="refusals"
      @close="doing = null"
      @done="carryOut"
    >
      <p class="subject">{{ isolateFigures(doing?.name ?? '') }}</p>
    </ActDialog>
  </LegalPage>
</template>

<style scoped>
.leaves { margin: 0; padding: 0; list-style: none; max-width: 46rem; color: var(--text-3); }
.links { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.links a { color: var(--text-2); }
.subject { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
/* What can be asked for is looked up and not read down: two beside each other where there is room. */
@media (min-width: 1100px) { .reach :deep(> ul) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: var(--space-6); } }
</style>
