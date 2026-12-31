<script setup>
/*
 * One entry of a register. How it stands leads, with what is wrong with it and the length of its time; its days stand beside it, on
 * coral once one of them is gone, and where the entry waits for somebody that one step stands on lime. What it says, what it rests on and
 * what was done with it are parts of one sheet under them, and what nobody recorded is one line there.
 *
 * The server says what may be done. A decision is made by somebody else on the approvals page, and
 * the document an entry rests on is kept by version.
 */
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import DeclaredForm from '../../components/legal/compliance/DeclaredForm.vue';
import DeclaredValue from '../../components/legal/compliance/DeclaredValue.vue';
import EntryLead from '../../components/legal/compliance/EntryLead.vue';
import EntryDates from '../../components/legal/compliance/EntryDates.vue';
import EvidenceList from '../../components/legal/compliance/EvidenceList.vue';
import ItsDraft from '../../components/legal/contracts/ItsDraft.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NoticeList from '../../components/legal/compliance/NoticeList.vue';
import QuoteText from '../../components/legal/QuoteText.vue';
import ReadInItsPaper from '../../components/legal/compliance/ReadInItsPaper.vue';
import RecordDeadlines from '../../components/legal/compliance/RecordDeadlines.vue';
import RunRows from '../../components/legal/compliance/RunRows.vue';
import RequirementGroups from '../../components/legal/compliance/RequirementGroups.vue';
import RecordState from '../../components/legal/RecordState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import WorkOn from '../../components/legal/work/WorkOn.vue';
import { compliance as api } from '../../api/endpoints.js';
import { useComplianceActions } from '../../composables/useComplianceActions.js';
import { useRecordResource, useLegalEntity, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useStepsAbout } from '../../components/legal/compliance/useStepsAbout.js';
import { entryDates, entryName, quoted, recordPlace, said, toneOf, wordFor } from '../../lib/compliance.js';
import { decisionFields, entryFields, entryHeld, entryPayload, evidenceFields, reviewFields } from '../../lib/complianceForms.js';
import { formatDate, formatDateTime, formatList } from '../../lib/format.js';
import { isOpenReview } from '../../lib/legalWork.js';

const props = defineProps({ workspace: { type: String, required: true } });

const { t, locale } = useI18n();
const { entityId } = useLegalEntity();
const router = useRouter();
const id = useRecordId('record');
const moduleKey = useRecordId('module');

const version = ref(0);
const actions = useComplianceActions(() => { version.value += 1; });
const { form, mayWrite, busy } = actions;

const answer = useRecordResource((entity, signal) => api.record(entity, id.value, signal), () => id.value);
watch(version, () => answer.load());

const record = computed(() => answer.data.value?.data ?? null);
const kind = computed(() => record.value.definition);
const name = computed(() => entryName(kind.value, record.value, { t, locale: locale.value }));
const place = computed(() => ({ workspace: props.workspace, entity: entityId.value }));

const line = (key) => record.value.fields.find((one) => one.key === key);
const wrong = computed(() => {
    const names = Object.fromEntries(kind.value.fields.map((field) => [field.key, said(field, locale.value)]));

    return [
        ...record.value.findings.map((finding) => (locale.value === 'ar' ? finding.ar : finding.en)),
        ...(record.value.missing.length > 0 ? [t('legal.compliance.stillMissing', { fields: formatList(record.value.missing.map((key) => names[key] ?? key), locale.value) })] : []),
    ];
});

/** The one step the entry waits for. */
const waits = computed(() => {
    const { may, decided } = record.value;
    if (mayWrite.value && may.confirm) return 'confirm';
    if (mayWrite.value && may.ask_for_decision) return 'ask';

    return decided?.state === 'pending' ? 'pending' : null;
});
/** What it says, and the names of what nobody recorded. */
const isBlank = (one) => !one || (!one.withheld && !one.erased && (one.value === null || one.value === '' || one.value === undefined || (Array.isArray(one.value) && one.value.length === 0)));
/** Its next days stand in the piece of its days, each with what falls on it, and are not said again among what it says. */
const inDays = computed(() => entryDates(record.value, kind.value, { t, locale: locale.value }).map(({ key }) => key));
const written = computed(() => kind.value.fields.filter((field) => !isBlank(line(field.key)) && !inDays.value.includes(field.key)));
const blank = computed(() => kind.value.fields.filter((field) => isBlank(line(field.key))).map((field) => said(field, locale.value)));

/** What is known about the entry besides its register's own fields, where it is known. */
const about = computed(() => {
    const { jurisdiction, authority, owner, confirmed_by: by, confirmed_at: at, retain_until: until, personal_data_erased_at: erased } = record.value;

    return [
        [t('legal.compliance.form.country'), jurisdiction && said(jurisdiction, locale.value, 'name')],
        [t('legal.compliance.registration.authority'), authority && said(authority, locale.value, 'name')],
        [t('legal.compliance.form.owner'), quoted(owner?.name) || t('legal.compliance.nobody')],
        [t('legal.compliance.entry.confirmedBy'), at && t('legal.compliance.entry.byOn', { name: quoted(by), moment: formatDateTime(at, locale.value) })],
        [t('legal.compliance.form.retainUntil'), until && formatDate(until, locale.value)],
        [t('legal.compliance.entry.erasedOn'), erased && formatDate(erased, locale.value)],
        [t('legal.compliance.entry.recordedBy'), t('legal.compliance.entry.byOn', { name: quoted(record.value.recorded_by), moment: formatDateTime(record.value.recorded_at, locale.value) })],
    ].filter(([, words]) => words);
});

/** The words of the document an entry was read from, as a quotation draws them. */
const passageOf = (one) => ({ quote: one.citation, quote_withheld: one.citation_withheld, cited_page: one.cited_page, cited_line: one.cited_line, cited_section: one.cited_section });
const wasRead = (one) => Boolean(one.citation || one.citation_withheld || one.cited_line);
/** What the document says of an obligation, once: where the entry repeats its passage word for word, the passage. */
const wordingOf = (one) => {
    const line = one.fields.find((field) => field.key === 'wording');

    return line && !line.withheld && line.value !== one.citation ? line.value : null;
};

const subject = computed(() => `compliance-records/${id.value}`);

const revise = () => actions.ask({
    title: said(kind.value, locale.value),
    fields: entryFields(kind.value, t),
    held: entryHeld(record.value),
    save: (values) => api.reviseRecord(entityId.value, id.value, entryPayload(values)),
});
/** `taken` is what somebody just took from the document, over what the version before it says. */
const replace = (taken = {}) => actions.ask({
    title: t('legal.compliance.entry.newVersion'),
    note: t('legal.compliance.entry.newVersionNote'),
    fields: entryFields(kind.value, t),
    held: [...entryHeld(record.value), ...Object.entries(taken).map(([key, value]) => ({ key, value }))],
    async save(values) {
        const made = await api.addVersion(entityId.value, id.value, entryPayload(values));
        router.push(recordPlace(props.workspace, moduleKey.value, made.data.id, entityId.value));
    },
});
const move = (status) => actions.act(`move-${status}`, () => api.moveRecord(entityId.value, id.value, status));
const confirm = () => actions.act('confirm', () => api.confirmRecord(entityId.value, id.value));
const askDecision = () => actions.ask({
    title: t('legal.compliance.decision.ask'),
    note: t('legal.compliance.decision.bySomebodyElse'),
    fields: decisionFields(t),
    save: (values) => api.askForDecision(entityId.value, id.value, values),
    saveLabel: t('legal.compliance.decision.ask'),
});
/** Somebody was asked to review it and has not finished. That one is given on, and no second is asked for. */
const isAsked = computed(() => record.value.work.some(isOpenReview));
const askReview = () => actions.ask({
    title: t('legal.compliance.review.ask'),
    fields: reviewFields(t, moduleKey.value),
    save: (values) => api.askForReview(entityId.value, subject.value, values),
    saveLabel: t('legal.compliance.review.ask'),
});
const { shown, begin } = useStepsAbout(actions, entityId, () => ({ compliance_record_id: record.value.id }));
const attach = () => actions.ask({
    title: t('legal.compliance.evidence.add'),
    note: t('legal.compliance.evidence.onFile'),
    fields: evidenceFields(t),
    save: (values) => api.attach(entityId.value, subject.value, values),
});
const detach = (one) => actions.act(`detach-${one.id}`, () => api.detach(entityId.value, subject.value, one.id));
const addUnder = (child) => actions.ask({
    title: said(child, locale.value),
    note: said(child, locale.value, 'about'),
    fields: entryFields(child, t),
    save: (values) => api.addRecord(entityId.value, { kind: child.key, parent_record_id: record.value.id, ...entryPayload(values) }),
});
</script>

<template>
  <LegalPage
    :title="record ? name : t(`legal.modules.${workspace}`)"
    :subtitle="record ? said(record, locale, 'kind_label') : null"
    whose
    :within="{ label: record ? said(record, locale, 'module_label') : t(`legal.modules.${workspace}`) }"
  >
    <RecordState :resource="answer" :title="t('legal.compliance.entry.notHere')" :body="t('legal.compliance.notHereBody')">
      <EntryLead :record="record" :kind="kind" :workspace="workspace" :entity="entityId" :wrong="wrong" :waits="waits">
        <template #step>
          <UiButton v-if="waits === 'confirm'" size="sm" variant="primary" :loading="busy === 'confirm'" @click="confirm">{{ t('legal.compliance.entry.confirm') }}</UiButton>
          <UiButton v-else-if="waits === 'ask'" size="sm" variant="primary" @click="askDecision">{{ t('legal.compliance.decision.ask') }}</UiButton>
          <router-link v-else to="/legal/approvals" class="where">{{ t('legal.compliance.decision.where') }}</router-link>
        </template>
        <template v-if="mayWrite" #acts>
          <UiButton v-if="record.may.revise" size="sm" @click="revise">{{ t('legal.compliance.revise') }}</UiButton>
          <UiButton v-if="record.may.supersede" size="sm" @click="replace()">{{ t('legal.compliance.entry.newVersion') }}</UiButton>
          <UiButton v-if="!isAsked" size="sm" @click="askReview">{{ t('legal.compliance.review.ask') }}</UiButton>
          <UiButton v-if="record.standing !== 'ended'" size="sm" @click="begin">{{ t('legal.compliance.workflow.begin') }}</UiButton>
          <UiButton v-for="status in record.may.move_to" :key="status" size="sm" variant="ghost" :loading="busy === `move-${status}`" @click="move(status)">
            {{ t('legal.compliance.entry.markAs', { status: wordFor(kind.statuses, status, locale) }) }}
          </UiButton>
        </template>
      </EntryLead>

      <Sheet :title="t('legal.compliance.entry.says')" quiet>
        <SheetPart v-if="record.work.length > 0" beside :title="t('legal.workOn.title')"><WorkOn :work="record.work" @changed="answer.load()" /></SheetPart>
        <SheetPart v-if="record.runs.length > 0" beside :title="t('legal.compliance.workflow.about')">
          <RunRows v-model:shown="shown" :runs="record.runs" :entity="entityId" :actions="actions" :version="version" />
        </SheetPart>
        <SheetPart v-if="record.deadlines.length > 0" beside :title="t('legal.compliance.deadline.title')"><RecordDeadlines :deadlines="record.deadlines" :settled="record.standing === 'ended'" /></SheetPart>

        <SheetPart beside :title="t('legal.compliance.entry.says')">
          <dl v-if="written.length > 0" class="fields">
            <div v-for="field in written" :key="field.key">
              <dt>{{ said(field, locale) }}</dt>
              <dd><DeclaredValue :field="field" :line="line(field.key)" :place="place" /></dd>
            </div>
          </dl>
          <p v-if="blank.length > 0" class="aside">{{ t('legal.compliance.notRecorded') }}: {{ formatList(blank, locale) }}</p>
          <div v-if="wasRead(record)" class="cited">
            <p class="aside">{{ t('legal.compliance.form.citation') }}</p>
            <span v-if="record.citation_withheld" class="aside">{{ t('legal.compliance.withheld') }}</span>
            <QuoteText :passage="passageOf(record)" />
          </div>
          <dl class="fields fields--about"><div v-for="[label, words] in about" :key="label"><dt>{{ label }}</dt><dd>{{ words }}</dd></div></dl>
        </SheetPart>

        <SheetPart v-if="record.decided && !(waits === 'ask' && record.decided.state === 'none')" beside :title="t('legal.compliance.decision.title')">
          <div class="decided">
            <StatusChip :tone="toneOf(record.decided.state)" :label="said(record.decided, locale)" />
            <p v-if="record.decided.requested_at" class="aside">{{ t('legal.compliance.decision.requested', { name: quoted(record.decided.requested_by), moment: formatDateTime(record.decided.requested_at, locale) }) }}</p>
            <p v-if="record.decided.decided_at" class="aside">{{ t('legal.compliance.decision.decided', { name: quoted(record.decided.decided_by), moment: formatDateTime(record.decided.decided_at, locale) }) }}</p>
            <p v-if="record.decided.reason" class="aside"><bdi>{{ record.decided.reason }}</bdi></p>
            <p v-if="record.decided.changed_since" class="warn">{{ t('legal.compliance.decision.changedSince') }}</p>
          </div>
        </SheetPart>

        <SheetPart v-for="child in record.registers_under" :key="child.key" beside :title="said(child, locale, 'plural')">
          <template v-if="mayWrite" #acts><UiButton size="sm" @click="addUnder(child)">{{ t('legal.compliance.addTo') }}</UiButton></template>
          <p v-if="!record.under_it.some((one) => one.kind === child.key)" class="aside">{{ t('legal.compliance.noEntries') }}</p>
          <ul v-else class="under">
            <li v-for="one in record.under_it.filter((entry) => entry.kind === child.key)" :key="one.id">
              <div class="under__what">
                <p class="under__head"><router-link :to="recordPlace(workspace, one.module, one.id, entityId)" class="under__name">{{ entryName(child, one, { t, locale }) }}</router-link> <StatusChip :tone="toneOf(one.standing)" :label="said(one, locale, 'standing_label')" /></p>
                <span v-if="wordingOf(one)" class="aside" dir="auto">{{ wordingOf(one) }}</span>
                <QuoteText v-if="wasRead(one)" :passage="passageOf(one)" />
                <span v-for="finding in one.findings" :key="finding.key" class="warn">{{ locale === 'ar' ? finding.ar : finding.en }}</span>
              </div>
              <EntryDates :record="one" :kind="child" />
            </li>
          </ul>
        </SheetPart>

        <SheetPart v-if="record.requirements.length > 0" beside :title="t('legal.compliance.asked')">
          <RequirementGroups :requirements="record.requirements" :words="answer.data.value.meta.words" :workspace="workspace" :entity="entityId" />
        </SheetPart>

        <SheetPart beside :title="t('legal.compliance.evidence.title')">
          <template v-if="mayWrite" #acts><UiButton size="sm" @click="attach">{{ t('legal.compliance.evidence.add') }}</UiButton></template>
          <p v-if="record.evidence.length === 0 && !record.document" class="aside">{{ t('legal.compliance.evidence.none') }}</p>
          <EvidenceList v-if="record.document" :evidence="[{ id: 'own', document: record.document, version: record.document.version, replaced_since: !record.document.is_current }]" :entity="entityId" />
          <EvidenceList v-if="record.evidence.length > 0" :evidence="record.evidence" :entity="entityId" :may-remove="mayWrite" @remove="detach" />
        </SheetPart>
      </Sheet>

      <NoticeList v-if="answer.data.value.meta.notices" :record="record" :words="answer.data.value.meta.notices" :entity="entityId" :actions="actions" />
      <ReadInItsPaper v-if="record.from_its_paper" :record="record" :entity="entityId" :workspace="workspace" :actions="actions" @replace="replace" />
      <ItsDraft v-if="record.kind === 'contract'" :key="record.id" :record="record" :entity="entityId" />
    </RecordState>

    <DeclaredForm v-bind="form" :entity="entityId" @close="actions.close" @saved="actions.saved" />
  </LegalPage>
</template>

<style scoped>
.where { font-size: var(--type-1); color: var(--text); text-decoration-line: underline; }
.aside { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.warn { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--watch); }
.decided { display: grid; justify-items: start; gap: var(--space-1); }
.fields { display: grid; gap: var(--space-4) var(--space-6); margin: 0; }
.fields dt { font-size: var(--type-1); color: var(--text-2); }
.fields dd { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.fields--about { padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.fields--about dd { font-size: var(--type-1); }
.under { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.under li { display: grid; gap: var(--space-1) var(--space-4); align-items: baseline; }
.under__what { display: grid; gap: var(--space-1); min-width: 0; }
.under__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; }
.under__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.under__name:hover { text-decoration: underline; }
@media (min-width: 760px) { .fields { grid-template-columns: 1fr 1fr; } .under li { grid-template-columns: minmax(0, 1fr) 16rem; } }
</style>
