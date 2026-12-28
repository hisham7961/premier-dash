<script setup>
/*
 * One template or one draft of a contract: where it stands, its words clause by clause, and what it
 * was filled with.
 *
 * The button at the top is the one thing to do next. Every change is a new version, and every act
 * answers with the text as it then stands. Nothing here sends a contract or signs one.
 */
import { computed, ref, watch } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import ApprovalDialog from '../../components/legal/ApprovalDialog.vue';
import ClauseWords from '../../components/legal/contracts/ClauseWords.vue';
import ClauseWriting from '../../components/legal/contracts/ClauseWriting.vue';
import ContractAside from '../../components/legal/contracts/ContractAside.vue';
import ContractStanding from '../../components/legal/contracts/ContractStanding.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OfficerMark from '../../components/legal/officer/OfficerMark.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import UiButton from '../../components/UiButton.vue';
import { contractTexts as api } from '../../api/endpoints.js';
import { formatNumber } from '../../lib/format.js';
import { inLocale, saidIn } from '../../lib/bilingual.js';
import { isolateFigures } from '../../components/figureText.js';
import { nextStep, placeFields, typedPlaces } from '../../lib/contractTexts.js';
import { titleOf } from '../../lib/legalWords.js';
import { useAct } from '../../composables/useAct.js';
import { useChoices } from '../../composables/useChoices.js';
import { useContractBeginning } from '../../composables/useContractBeginning.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useRecordId } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`legal.contractText.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });

const id = useRecordId('text');
const record = useEntityResource((entity, signal) => api.one(entity, id.value, signal), () => id.value);
const text = computed(() => record.data.value?.data ?? null);
const isDraft = computed(() => text.value.kind === 'draft');

/** What did not come off beside something that did: the words are saved and their paper was not made. */
const beside = ref([]);
function changed(answer) {
    record.data.value = { data: answer.data };
    beside.value = answer.meta.beside;
    writing.value = false;
}

const title = computed(() => (text.value ? titleOf(text.value, locale.value) ?? t('legal.document.nameWithheld') : word('title')));
const subtitle = computed(() => (text.value ? word(text.value.kind === 'draft' ? 'draftOf' : 'templateOf', { type: inLocale(text.value.contract_type_label, 'name', locale.value) }) : null));

/* ── An earlier version, read and never changed ───────────────────────────────────────── */

const older = ref(null);
const version = useResource((signal) => api.version(text.value.legal_entity_id, text.value.id, older.value, signal));
const shown = computed(() => (older.value === null ? text.value : (version.isReady.value && version.data.value?.data) || null));

function read(wanted) {
    older.value = wanted;
    if (wanted !== null) version.load();
}

/* ── Writing ──────────────────────────────────────────────────────────────────────────── */

const writing = ref(false);
watch(() => text.value?.id, (is) => {
    beside.value = [];
    read(null);
    // A template begins as headings with nothing under them, and there is nothing to read in it yet.
    writing.value = is !== undefined && text.value.may_write && text.value.version === 1 && text.value.kind === 'template'
        && text.value.clauses.every((clause) => !clause.text && !clause.text_ar);
});
watch(() => text.value?.version, () => read(null));

/* ── What can be done ─────────────────────────────────────────────────────────────────── */

const step = computed(() => nextStep(text.value));
const dialog = useDialog(changed);
const beginning = useContractBeginning();
const choices = useChoices();
const deciding = ref(null);

const act = (name, payload) => api.act(text.value.legal_entity_id, text.value.id, name, payload);
const asItStands = () => ({ based_on_version: text.value.version });

const steps = {
    decide: { label: 'legal.letter.approval.decide', does: () => { deciding.value = text.value.approval.id; } },
    write: { label: 'legal.contractText.write', does: () => { read(null); writing.value = true; } },
    draft: { label: 'legal.contractText.begin.draft', does: () => beginning.draft(text.value.legal_entity_id, { template: text.value.id }) },
    fill: {
        label: 'legal.contractText.fill.do',
        does: () => dialog.ask({
            title: word('fill.do'),
            action: word('fill.do'),
            body: word('fill.body'),
            fields: placeFields(text.value, { t, locale: locale.value }),
            send: (body) => act('places', { ...asItStands(), places: typedPlaces(text.value, body) }),
        }),
    },
    ask: {
        label: 'legal.letter.approval.ask',
        does: () => dialog.ask({
            title: t('legal.letter.approval.ask'),
            action: t('legal.letter.approval.ask'),
            body: word('approval.askBody'),
            size: 'sm',
            fields: [{ key: 'note', type: 'long', label: t('legal.letter.approval.note') }],
            send: (body) => act('approval-request', body),
        }),
    },
    signed: {
        label: 'legal.contractText.end.signed',
        does: () => dialog.ask({
            title: word('end.signed'),
            action: word('end.signed'),
            body: word('end.signedBody'),
            fields: [choices.paper(text.value.legal_entity_id, { key: 'document_id', label: word('end.paper'), hint: word('end.paperHint'), required: true }, { classification: 'contract', state: 'active' })],
            send: (body) => act('ending', body),
        }),
    },
};

const putAside = () => dialog.ask({
    title: word('end.aside'),
    action: word('end.aside'),
    body: word(isDraft.value ? 'end.asideDraft' : 'end.asideTemplate'),
    size: 'sm',
    fields: [{ key: 'because', type: 'long', label: word('end.why'), required: true }],
    send: (body) => act('ending', body),
});
const askModel = (clause) => dialog.ask({
    title: word('model.ask'),
    action: word('model.do'),
    body: word('model.told'),
    fields: [{ key: 'says', type: 'long', label: word('model.says'), hint: word('model.saysHint'), required: true }],
    send: (body) => act('wording', { ...asItStands(), clause: clause.key, ...body }),
});

const { busy, refusals, run } = useAct();
/** Which button is under way: the key of a clause, or the paper. */
const doing = ref(null);
async function at(what, work) {
    doing.value = what;
    await run(async () => changed(await work()));
    doing.value = null;
}
const takeOver = (clause) => at(clause.key, () => act('wording-accepted', { ...asItStands(), clause: clause.key }));
const makePaper = () => at('paper', () => act('paper'));
</script>

<template>
  <LegalPage :title="title" :subtitle="subtitle" whose>
    <template #actions>
      <template v-if="text && !writing">
        <UiButton v-if="step" variant="primary" :loading="step === 'draft' && beginning.dialog.opening.value !== null" @click="steps[step].does()">{{ t(steps[step].label) }}</UiButton>
        <template v-if="text.may_write">
          <UiButton v-if="step !== 'write'" variant="secondary" @click="steps.write.does()">{{ word('write') }}</UiButton>
          <UiButton v-if="text.may_make_its_paper" variant="secondary" :loading="busy && doing === 'paper'" @click="makePaper">{{ word('makePaper') }}</UiButton>
          <UiButton variant="ghost" @click="putAside">{{ word('end.aside') }}</UiButton>
        </template>
      </template>
    </template>

    <RecordState :resource="record" :title="word('notFoundTitle')" :body="word('notFoundBody')">
      <RefusalNote :reasons="refusals" />
      <AlertBanner v-for="one in beside" :key="one.key" tone="info" :title="inLocale(one, 'text', locale)" />

      <ContractStanding :text="text" />
      <OfficerMark :trace="text.from_the_officer" />

      <div class="columns" :class="{ 'columns--one': writing }">
        <PageSection :title="word('words')" class="column">
          <ClauseWriting v-if="writing" :text="text" @close="writing = false" @changed="changed" />
          <template v-else>
            <p v-if="text.withheld_because || text.erased_at" class="none">{{ text.erased_at ? word('erased') : saidIn(text.withheld_because, locale) }}</p>
            <template v-else>
              <AlertBanner v-if="older !== null" tone="info" class="older" :title="isolateFigures(t('legal.letter.reply.readOnly', { n: number(older), latest: number(text.version) }))">
                <template #actions><UiButton size="sm" variant="ghost" @click="read(null)">{{ t('legal.letter.reply.latest') }}</UiButton></template>
              </AlertBanner>
              <ResourceState v-if="!shown" :resource="version" :rows="5" />
              <ClauseWords v-else :clauses="shown.clauses" :language="text.language" :draft="isDraft">
                <template v-if="text.may_write && older === null" #acts="{ clause, nth }">
                  <UiButton v-if="clause.by === 'model'" size="sm" variant="secondary" :loading="busy && doing === clause.key" :aria-label="`${word('model.takeOver')}: ${nth}`" @click="takeOver(clause)">{{ word('model.takeOver') }}</UiButton>
                  <UiButton v-if="text.model.can_be_asked" size="sm" variant="ghost" :aria-label="`${word('model.ask')}: ${nth}`" @click="askModel(clause)">{{ word('model.ask') }}</UiButton>
                </template>
              </ClauseWords>
              <p v-if="text.may_write && older === null && !text.model.can_be_asked" class="foot">{{ word('model.notNow', { why: saidIn(text.model.why_not, locale) }) }}</p>
            </template>
          </template>
        </PageSection>
        <div v-if="!writing" class="column column--beside">
          <ContractAside :text="text" :reading="older" @read="read" @decide="deciding = text.approval.id" />
        </div>
      </div>

      <LegalDialog :dialog="dialog" />
      <LegalDialog :dialog="beginning.dialog" />
      <ApprovalDialog :approval="deciding" @close="deciding = null" @decided="record.load()" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.columns { display: grid; gap: var(--space-5); }
.column { min-width: 0; }
.column--beside { display: grid; align-content: start; gap: var(--space-5); }
/* A narrow column: the button stays at the end of its heading, level with it, and its words end
   where the column does. */
.column--beside :deep(.section__names) { flex-basis: 7rem; }
.column--beside :deep(.section__head) { align-items: center; }
.column--beside :deep(.section__head > .btn) { margin-block: calc(-1 * var(--space-1)); margin-inline-end: calc(-1 * var(--space-3)); }
.older { margin-block-end: var(--space-3); }
.none, .foot { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.foot { margin-block-start: var(--space-2); font-size: var(--type-1); }
@media (min-width: 1100px) {
    .columns:not(.columns--one) { grid-template-columns: minmax(0, 2.4fr) minmax(0, 1fr); gap: var(--space-6); }
}
</style>
