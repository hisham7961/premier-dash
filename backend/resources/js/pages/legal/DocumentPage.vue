<script setup>
/*
 * One paper: how long it has left, what it says and in which words, and what became of its file.
 *
 * Every act answers with the paper as it then stands, and that answer replaces the one on screen.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import AlertBanner from '../../components/AlertBanner.vue';
import AskButton from '../../components/AskButton.vue';
import Desk from '../../components/legal/Desk.vue';
import DocumentClauses from '../../components/legal/documents/DocumentClauses.vue';
import DocumentCopies from '../../components/legal/documents/DocumentCopies.vue';
import DocumentDetails from '../../components/legal/documents/DocumentDetails.vue';
import DocumentFile from '../../components/legal/documents/DocumentFile.vue';
import DocumentHistory from '../../components/legal/documents/DocumentHistory.vue';
import DocumentKeeping from '../../components/legal/documents/DocumentKeeping.vue';
import DocumentLinks from '../../components/legal/documents/DocumentLinks.vue';
import DocumentStanding from '../../components/legal/documents/DocumentStanding.vue';
import DocumentUses from '../../components/legal/documents/DocumentUses.vue';
import DocumentValues from '../../components/legal/documents/DocumentValues.vue';
import DocumentVersions from '../../components/legal/documents/DocumentVersions.vue';
import DotCount from '../../components/layout/DotCount.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import RecordLead from '../../components/legal/RecordLead.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import UiButton from '../../components/UiButton.vue';
import UploadDialog from '../../components/legal/documents/UploadDialog.vue';
import { legal as api } from '../../api/endpoints.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { saveResponse } from '../../lib/download.js';
import { FILE_NOTE, nameOf, named, titleOf } from '../../lib/legalWords.js';
import { useAct } from '../../composables/useAct.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCopies } from '../../composables/useCopies.js';
import { useRecordResource, useRecordId } from '../../composables/useLegalScope.js';
import { useFollowing, WHILE_A_FILE_WAITS } from '../../composables/useBooks.js';
import { useLegalVocabulary } from '../../stores/legalVocabulary.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const words = useLegalVocabulary();
words.ensure('documents');

const id = useRecordId('document');
const record = useRecordResource((entity, signal) => api.document(entity, id.value, signal), () => id.value);
const paper = computed(() => record.data.value?.data ?? null);
useFollowing(record, () => paper.value?.file?.state === 'waiting', WHILE_A_FILE_WAITS);

/** The paper as an act left it, or read again where the act answered with something else. */
function changed(detail) {
    if (detail) record.data.value = { data: detail };
    else record.load();
}

const title = computed(() => {
    if (!paper.value) return t('legal.document.title');

    return titleOf(paper.value, locale.value) ?? t('legal.document.nameWithheld');
});
const kind = computed(() => paper.value && words.label('documents', 'category_labels', paper.value.classification));
/** Its number and who gave it, or that its names are kept from this reader. */
const under = computed(() => (!paper.value ? null
    : paper.value.masked ? t('legal.document.namesWithheldWhy')
    : isolateFigures([paper.value.reference, nameOf(paper.value.authority, locale.value)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ')) || null));
/** A kind of paper that never ends has nothing to count, and is not told that it lacks a date. Nor is a draft. */
const ends = computed(() => !paper.value.drafted_as && (paper.value.expires_on !== null
    || (words.read('documents')?.expirable_categories ?? []).includes(paper.value.classification)));

/** Whether anything was read off it. A paper that gave nothing is its details, across the page. */
const says = computed(() => paper.value.values.length > 0 || paper.value.clauses.some(({ found }) => found));

/** Everything that was read off it, each named once, and of those what nobody has settled. */
const read = computed(() => [...new Set([
    ...paper.value.values.map(({ kind: key }) => t(`legal.document.valueKind.${key}`)),
    ...paper.value.clauses.filter(({ found }) => found).map(({ clause }) => words.label('documents', 'clause_labels', clause)),
])]);
const toSettle = computed(() => [...new Set([
    ...paper.value.values.filter(({ state }) => state === 'proposed').map(({ kind: key }) => t(`legal.document.valueKind.${key}`)),
    ...paper.value.clauses.filter(({ found, review_state: state }) => found && state === 'proposed').map(({ clause }) => words.label('documents', 'clause_labels', clause)),
])]);

/** What the head says of it: how long it holds, or of a paper that never ends the day it was given. In its corner stands what was read off it and waits for somebody. */
const leads = computed(() => ({
    ...(ends.value ? { document: paper.value } : {
        label: paper.value.issued_on ? t('legal.document.field.issued') : null,
        statement: paper.value.issued_on ? formatDate(paper.value.issued_on, locale.value) : null,
        large: true,
    }),
    standingTitle: t(toSettle.value.length > 0 ? 'legal.folder.toSettle' : 'legal.folder.settled'),
    standsIn: toSettle.value.length > 0 && auth.can('legal.manage_documents') ? 'lime' : null,
}));

/** Where what follows can be wrong or is not all there: words out of a picture, pages nobody read. */
const doubt = computed(() => {
    const { recognition, sentence, unread = [] } = paper.value.file ?? {};
    if (!recognition && unread.length === 0) return null;

    return {
        title: t(`legal.document.file.${recognition ? 'recognised' : 'inPart'}`),
        body: isolateFigures([recognition && sentence, ...unread].filter(Boolean).join(' ')),
    };
});

const newest = computed(() => paper.value.version_chain.at(-1));
/** Who took it out of use, and why. */
const retired = computed(() => {
    const told = paper.value.retirement;

    return told && t(`legal.document.keep.${told.reason_withheld ? 'retiredByOnly' : 'retiredBy'}`, {
        who: named(told.by), date: formatDate(told.at, locale.value), reason: named(told.reason),
    });
});
/** Who hid it from everybody else, and why. Only ever answered to somebody who may read it. */
const hidden = computed(() => t('legal.document.privileged.by', {
    who: named(paper.value.privilege.by), date: formatDate(paper.value.privilege.at, locale.value), reason: named(paper.value.privilege.reason),
}));
const maySave = computed(() => auth.can('legal.manage_documents'));
/** A contract can be asked about. One that is privileged is given to no assistant, and a draft is no contract yet. */
const isAskedAbout = computed(() => paper.value.classification === 'contract' && !paper.value.privilege && !paper.value.drafted_as);

const fetching = useAct();
const { fileOf } = useCopies();
const download = () => fetching.run(async () => {
    await saveResponse(await fileOf(paper.value.legal_entity_id, paper.value.id), paper.value.original_name ?? `document-${paper.value.id}`);
});

const replacing = ref(false);
function replaced(document) {
    replacing.value = false;
    router.push({ name: 'legal.document', params: { document: document.id }, query: { entity: document.legal_entity_id } });
}
</script>

<template>
  <LegalPage :title="title" :record="kind ?? t('legal.document.title')" :under="under" whose>
    <template #actions>
      <template v-if="paper">
        <AskButton v-if="isAskedAbout" kind="agreement" :id="paper.id" :label="title" />
        <UiButton v-if="paper.may_download" variant="secondary" :loading="fetching.busy.value" @click="download">{{ t('legal.document.download') }}</UiButton>
        <UiButton v-if="maySave && paper.state === 'active'" variant="secondary" @click="replacing = true">{{ t('legal.document.upload.newer') }}</UiButton>
      </template>
    </template>

    <RecordState :resource="record" :title="t('legal.document.notFoundTitle')" :body="t('legal.document.notFoundBody')">
      <RefusalNote :reasons="fetching.refusals.value" />

      <AlertBanner v-if="paper.drafted_as" tone="info" :title="t('legal.contractText.onItsPaper')">
        <template #actions>
          <OpenableLink class="newest" :to="{ name: 'legal.contractText', params: { text: paper.drafted_as.id }, query: { entity: paper.legal_entity_id } }">{{ t('legal.contractText.openDraft') }}</OpenableLink>
        </template>
      </AlertBanner>
      <AlertBanner v-if="paper.state === 'superseded'" tone="info" :title="t('legal.document.supersededNote')">
        <template #actions>
          <OpenableLink class="newest" :to="{ name: 'legal.document', params: { document: newest.id }, query: { entity: paper.legal_entity_id } }">
            {{ isolateFigures(t('legal.document.openVersion', { n: formatNumber(newest.version, { locale }) })) }}
          </OpenableLink>
        </template>
      </AlertBanner>
      <AlertBanner v-else-if="paper.state === 'retired'" tone="info" :title="t('legal.document.retiredNote')" :body="retired" />

      <AlertBanner v-if="paper.privilege" tone="info" :title="t('legal.document.privileged.title')" :body="hidden">
        <template v-if="paper.privilege.legal_case_id" #actions>
          <OpenableLink class="newest" :to="{ name: 'legal.case', params: { case: paper.privilege.legal_case_id }, query: { entity: paper.legal_entity_id } }">{{ t('legal.document.privileged.openCase') }}</OpenableLink>
        </template>
      </AlertBanner>

      <AlertBanner v-if="paper.scan_state === 'waiting'" v-bind="FILE_NOTE.waiting" :title="t('legal.document.file.unscanned')" :body="paper.file.scan.sentence" />
      <AlertBanner v-else-if="paper.file && !paper.file.readable" v-bind="FILE_NOTE[paper.file.state] ?? {}" :title="t(`legal.document.file.${paper.file.state}`)" :body="paper.file.sentence" />
      <AlertBanner v-if="doubt" v-bind="doubt" />
      <AlertBanner v-for="warning in paper.file?.warnings ?? []" :key="warning" :title="t('legal.document.file.instructions')" :body="warning" />

      <component :is="ends ? DocumentStanding : RecordLead" v-bind="leads" @changed="changed">
        <template v-if="read.length > 0" #standing>
          <DotCount :count="toSettle.length || read.length" :of="read.length" :lines="2" />
          <p class="settle">{{ formatList(toSettle.length > 0 ? toSettle : read, locale) }}</p>
        </template>
      </component>

      <Desk>
        <DocumentValues :document="paper" @changed="changed" />
        <DocumentClauses :document="paper" @changed="changed" />
        <DocumentUses :document="paper" />
        <DocumentVersions :document="paper" />
        <DocumentFile v-if="!says" :document="paper" @changed="changed" />
        <template #side>
          <DocumentDetails :document="paper" @changed="changed" />
          <DocumentLinks :document="paper" @changed="changed" />
          <DocumentCopies :document="paper" />
          <DocumentKeeping :document="paper" @changed="changed" />
          <DocumentFile v-if="says" :document="paper" @changed="changed" />
          <DocumentHistory :document="paper" />
        </template>
      </Desk>

      <UploadDialog :open="replacing" :entity="paper.legal_entity_id" :replaces="paper" @close="replacing = false" @added="replaced" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.newest { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--brand-ink); }
.settle { margin: var(--space-2) 0 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
</style>
