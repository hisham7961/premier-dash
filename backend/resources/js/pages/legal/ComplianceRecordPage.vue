<script setup>
/*
 * One entry of a register: what is wrong with it first, then what it says, what it rests on, and
 * what may be done with it.
 *
 * The server says what may be done. A decision is made by somebody else on the approvals page, and
 * the document an entry rests on is kept by version.
 */
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import DeclaredForm from '../../components/legal/compliance/DeclaredForm.vue';
import DeclaredValue from '../../components/legal/compliance/DeclaredValue.vue';
import EntryDates from '../../components/legal/compliance/EntryDates.vue';
import EvidenceList from '../../components/legal/compliance/EvidenceList.vue';
import ItsDraft from '../../components/legal/contracts/ItsDraft.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListedMark from '../../components/legal/compliance/ListedMark.vue';
import NoticeList from '../../components/legal/compliance/NoticeList.vue';
import PageSection from '../../components/PageSection.vue';
import QuoteText from '../../components/legal/QuoteText.vue';
import ReadInItsPaper from '../../components/legal/compliance/ReadInItsPaper.vue';
import RecordDeadlines from '../../components/legal/compliance/RecordDeadlines.vue';
import RunRows from '../../components/legal/compliance/RunRows.vue';
import RequirementGroups from '../../components/legal/compliance/RequirementGroups.vue';
import RecordState from '../../components/legal/RecordState.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import WorkOn from '../../components/legal/work/WorkOn.vue';
import { compliance as api } from '../../api/endpoints.js';
import { useComplianceActions } from '../../composables/useComplianceActions.js';
import { useRecordResource, useLegalEntity, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useStepsAbout } from '../../components/legal/compliance/useStepsAbout.js';
import { entryName, quoted, recordPlace, referenceOf, said, toneOf, wordFor } from '../../lib/compliance.js';
import { decisionFields, entryFields, entryHeld, entryPayload, evidenceFields, reviewFields } from '../../lib/complianceForms.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../lib/format.js';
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
      <section class="stands">
        <p class="stands__line">
          <StatusChip :tone="toneOf(record.standing)" :label="said(record, locale, 'standing_label')" />
          <span>{{ said(record, locale, 'status_label') }}</span>
          <span v-if="record.reference">{{ referenceOf(kind, record, locale).label }} <bdi class="mono">{{ record.reference }}</bdi></span>
          <span v-if="kind.versioned">{{ t('legal.compliance.evidence.version', { n: formatNumber(record.version, { locale }) }) }}</span>
          <router-link v-if="record.superseded_by_id" :to="recordPlace(workspace, moduleKey, record.superseded_by_id, entityId)" class="link">{{ t('legal.compliance.entry.newerVersion') }}</router-link>
          <router-link v-if="record.supersedes_id" :to="recordPlace(workspace, moduleKey, record.supersedes_id, entityId)" class="link">{{ t('legal.compliance.entry.olderVersion') }}</router-link>
        </p>
        <EntryDates :record="record" :kind="kind" />
        <ul v-if="wrong.length > 0" class="wrong"><li v-for="sentence in wrong" :key="sentence">{{ sentence }}</li></ul>
        <ListedMark v-for="mark in record.listed ?? []" :key="mark.name" :mark="mark" :name="mark.name" :entity="entityId" />
        <p v-if="mayWrite" class="do">
          <UiButton v-if="record.may.confirm" size="sm" variant="primary" :loading="busy === 'confirm'" @click="confirm">{{ t('legal.compliance.entry.confirm') }}</UiButton>
          <UiButton v-if="record.may.ask_for_decision" size="sm" variant="primary" @click="askDecision">{{ t('legal.compliance.decision.ask') }}</UiButton>
          <UiButton v-if="record.may.revise" size="sm" @click="revise">{{ t('legal.compliance.revise') }}</UiButton>
          <UiButton v-if="record.may.supersede" size="sm" @click="replace()">{{ t('legal.compliance.entry.newVersion') }}</UiButton>
          <UiButton v-if="!isAsked" size="sm" @click="askReview">{{ t('legal.compliance.review.ask') }}</UiButton>
          <UiButton v-if="record.standing !== 'ended'" size="sm" @click="begin">{{ t('legal.compliance.workflow.begin') }}</UiButton>
          <UiButton v-for="status in record.may.move_to" :key="status" size="sm" variant="ghost" :loading="busy === `move-${status}`" @click="move(status)">
            {{ t('legal.compliance.entry.markAs', { status: wordFor(kind.statuses, status, locale) }) }}
          </UiButton>
        </p>
      </section>

      <PageSection v-if="record.work.length > 0" :title="t('legal.workOn.title')">
        <WorkOn :work="record.work" @changed="answer.load()" />
      </PageSection>

      <PageSection v-if="record.runs.length > 0" :title="t('legal.compliance.workflow.about')">
        <RunRows v-model:shown="shown" :runs="record.runs" :entity="entityId" :actions="actions" :version="version" />
      </PageSection>

      <PageSection v-if="record.deadlines.length > 0" :title="t('legal.compliance.deadline.title')">
        <RecordDeadlines :deadlines="record.deadlines" :settled="record.standing === 'ended'" />
      </PageSection>

      <PageSection v-if="record.decided" :title="t('legal.compliance.decision.title')">
        <div class="decided">
          <StatusChip :tone="toneOf(record.decided.state)" :label="said(record.decided, locale)" />
          <p v-if="record.decided.requested_at" class="quiet">{{ t('legal.compliance.decision.requested', { name: quoted(record.decided.requested_by), moment: formatDateTime(record.decided.requested_at, locale) }) }}</p>
          <p v-if="record.decided.decided_at" class="quiet">{{ t('legal.compliance.decision.decided', { name: quoted(record.decided.decided_by), moment: formatDateTime(record.decided.decided_at, locale) }) }}</p>
          <p v-if="record.decided.reason" class="quiet"><bdi>{{ record.decided.reason }}</bdi></p>
          <p v-if="record.decided.changed_since" class="warn">{{ t('legal.compliance.decision.changedSince') }}</p>
          <router-link v-if="record.decided.state === 'pending'" to="/legal/approvals" class="link">{{ t('legal.compliance.decision.where') }}</router-link>
        </div>
      </PageSection>

      <NoticeList v-if="answer.data.value.meta.notices" :record="record" :words="answer.data.value.meta.notices" :entity="entityId" :actions="actions" />

      <PageSection :title="t('legal.compliance.entry.says')">
        <dl class="fields">
          <div v-for="field in kind.fields" :key="field.key">
            <dt>{{ said(field, locale) }}</dt>
            <dd><DeclaredValue :field="field" :line="line(field.key)" :place="place" /></dd>
          </div>
          <div v-if="wasRead(record)" class="fields__wide">
            <dt>{{ t('legal.compliance.form.citation') }}</dt>
            <dd>
              <span v-if="record.citation_withheld" class="quiet">{{ t('legal.compliance.withheld') }}</span>
              <QuoteText :passage="passageOf(record)" />
            </dd>
          </div>
          <div v-for="[label, words] in about" :key="label"><dt>{{ label }}</dt><dd>{{ words }}</dd></div>
        </dl>
      </PageSection>

      <ItsDraft v-if="record.kind === 'contract'" :key="record.id" :record="record" :entity="entityId" />

      <ReadInItsPaper v-if="record.from_its_paper" :record="record" :entity="entityId" :workspace="workspace" :actions="actions" @replace="replace" />

      <PageSection v-for="child in record.registers_under" :key="child.key" :title="said(child, locale, 'plural')">
        <template v-if="mayWrite" #actions><UiButton size="sm" @click="addUnder(child)">{{ t('legal.compliance.addTo') }}</UiButton></template>
        <p v-if="!record.under_it.some((one) => one.kind === child.key)" class="quiet">{{ t('legal.compliance.noEntries') }}</p>
        <ul v-else class="under">
          <li v-for="one in record.under_it.filter((entry) => entry.kind === child.key)" :key="one.id">
            <div class="under__what">
              <router-link :to="recordPlace(workspace, one.module, one.id, entityId)" class="under__name">{{ entryName(child, one, { t, locale }) }}</router-link>
              <span v-if="wordingOf(one)" class="quiet" dir="auto">{{ wordingOf(one) }}</span>
              <QuoteText v-if="wasRead(one)" :passage="passageOf(one)" />
              <span v-for="finding in one.findings" :key="finding.key" class="warn">{{ locale === 'ar' ? finding.ar : finding.en }}</span>
            </div>
            <StatusChip :tone="toneOf(one.standing)" :label="said(one, locale, 'standing_label')" />
            <EntryDates :record="one" :kind="child" />
          </li>
        </ul>
      </PageSection>

      <PageSection v-if="record.requirements.length > 0" :title="t('legal.compliance.asked')">
        <RequirementGroups :requirements="record.requirements" :words="answer.data.value.meta.words" :workspace="workspace" :entity="entityId" />
      </PageSection>

      <PageSection :title="t('legal.compliance.evidence.title')">
        <template v-if="mayWrite" #actions><UiButton size="sm" @click="attach">{{ t('legal.compliance.evidence.add') }}</UiButton></template>
        <p v-if="record.evidence.length === 0 && !record.document" class="quiet">{{ t('legal.compliance.evidence.none') }}</p>
        <EvidenceList v-if="record.document" :evidence="[{ id: 'own', document: record.document, version: record.document.version, replaced_since: !record.document.is_current }]" :entity="entityId" />
        <EvidenceList v-if="record.evidence.length > 0" :evidence="record.evidence" :entity="entityId" :may-remove="mayWrite" @remove="detach" />
      </PageSection>
    </RecordState>

    <DeclaredForm v-bind="form" :entity="entityId" @close="actions.close" @saved="actions.saved" />
  </LegalPage>
</template>

<style scoped>
.stands { display: grid; gap: var(--space-2); padding: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.stands__line { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.wrong { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); color: var(--warning-text); }
.do { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-1) 0 0; }
.link { font-size: var(--type-1); color: var(--brand-ink); text-decoration-line: underline; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.warn { margin: 0; font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--warning-text); }
.decided { display: grid; justify-items: start; gap: var(--space-2); }
.fields { display: grid; gap: 0 var(--space-6); margin: 0; border-block-end: 1px solid var(--border); }
.fields > div { padding: var(--space-3) 0; border-block-start: 1px solid var(--border); }
.fields dt { font-size: var(--type-1); color: var(--text-muted); }
.fields__wide { grid-column: 1 / -1; }
.fields dd { margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.under { margin: 0; padding: 0; list-style: none; border-block: 1px solid var(--border); }
.under li { display: grid; gap: var(--space-1) var(--space-4); align-items: baseline; padding: var(--space-3) var(--space-1); }
.under li + li { border-block-start: 1px solid var(--border); }
.under__what { display: grid; gap: var(--space-1); min-width: 0; }
.under__name { font-size: var(--type-2); font-weight: 500; color: var(--text); text-decoration: none; }
.under__name:hover { text-decoration: underline; }
@media (min-width: 760px) { .fields { grid-template-columns: 1fr 1fr; } .under li { grid-template-columns: minmax(0, 1fr) 9rem 16rem; } }
</style>
