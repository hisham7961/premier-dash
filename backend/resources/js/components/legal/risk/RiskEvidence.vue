<script setup>
/*
 * What a risk rests on: each piece of evidence, the paper it is, the fingerprint of that paper and the
 * figures it bears on. A risk is confirmed here, on the strength of them.
 *
 * Papers tied to the risk from their own page stand beneath. They are evidence once somebody takes them
 * as such, which says what each of them shows.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import DataTable from '../../DataTable.vue';
import LegalDialog from '../LegalDialog.vue';
import ListNotes from '../ListNotes.vue';
import NameCell from '../NameCell.vue';
import RowList from '../RowList.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import { risks as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { choices, EVIDENCE_KINDS, nameIn, SOURCES } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    risk: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const opens = useOpenable();
const { paper } = useChoices();
const word = (key, params) => t(`legal.risk.evidence.${key}`, params);
const mayAdd = computed(() => props.mayWrite && !props.risk.is_closed);

const columns = computed(() => [
    { key: 'reference', label: word('reference'), primary: true, prose: true },
    { key: 'kind', label: word('kind') },
    { key: 'provenance', label: word('source') },
    ...(props.risk.evidence.some((one) => one.content_digest) ? [{ key: 'content_digest', label: word('fingerprint'), nowrap: true }] : []),
    { key: 'recorded_at', label: word('on'), align: 'end', nowrap: true },
]);
/** Where none of it is a file kept here, no row has a fingerprint, and that is said once. */
const unprinted = computed(() => (props.risk.evidence.length > 0 && !props.risk.evidence.some((one) => one.content_digest) ? [`${word('fingerprint')}: ${word('noFingerprint')}`] : []));

const titleOf = (row) => inLocale(row, 'title', locale.value) ?? word('paperOutOfSight');
/** A paper goes by its title, and anything else by what it was called when it was put on record. */
const named = (row) => (row.document ? titleOf(row.document) : row.reference ?? t('legal.risk.withheld'));
const bearsOn = (row) => word('bearsOn', { figures: formatList(row.affects.map((figure) => inLocale(figure, 'label', locale.value)), locale.value) });

/* ── Adding to it ──────────────────────────────────────────────────────────────────────── */

const dialog = useDialog(() => emit('changed'));
const isFiled = ({ kept }) => kept === 'filed';

/** With a paper that is tied to the risk already, that one is offered. */
const add = (tied = null) => dialog.ask(async () => {
    const { data: vocabulary } = await api.vocabulary();

    return {
        title: word('add'),
        action: word('attach'),
        fields: [
            { key: 'kept', type: 'choice', label: word('where'), options: choices(['filed', 'elsewhere'], t, 'legal.risk.evidence.kept'), start: 'filed', required: true, wide: true },
            paper(props.risk.legal_entity_id, { hint: word('paperHint'), options: tied ? [{ value: tied.id, label: titleOf(tied) }] : [], required: true, when: isFiled }),
            { key: 'reference', type: 'text', label: word('reference'), hint: word('referenceHint'), required: true, wide: true, when: (said) => !isFiled(said) },
            { key: 'kind', type: 'choice', label: word('kind'), options: choices(EVIDENCE_KINDS, t, 'legal.risk.evidenceKind'), start: 'document', required: true },
            { key: 'provenance', type: 'choice', label: word('source'), options: choices(SOURCES, t, 'legal.risk.source'), start: 'observed', required: true },
            { key: 'description', type: 'long', label: word('says') },
            { key: 'affects', type: 'several', label: word('affects'), hint: word('affectsHint'), options: vocabulary.affected_figures.map((figure) => ({ value: figure.code, label: inLocale(figure, 'label', locale.value) })) },
        ],
        held: tied ? { legal_document_id: tied.id } : {},
        send: ({ kept, ...body }) => api.addEvidence(props.risk.legal_entity_id, props.risk.id, body),
        said: word('added'),
    };
}, tied ? `paper-${tied.id}` : 'evidence');

const tied = computed(() => props.risk.tied_papers.map((one) => ({ key: one.id, one, name: titleOf(one), to: opens(one.to) })));

/* ── Confirming the risk ───────────────────────────────────────────────────────────────── */

const next = computed(() => props.risk.may_promote_to[0] ?? null);
const confirming = ref(false);

/** Something the rule turns on is open, so only an authority's own decision confirms it as it stands. */
const isOpen = computed(() => props.risk.applicability.rule !== null && props.risk.applicability.answer !== 'matched');
const confirmFields = computed(() => {
    const decision = { key: 'determining_document', type: 'text', label: t('legal.risk.confirm.document'), wide: true };

    if (next.value === 'determined') return [{ ...decision, hint: t('legal.risk.confirm.documentHint'), required: true }];

    return isOpen.value ? [{ ...decision, hint: t('legal.risk.confirm.documentInstead') }] : [];
});
</script>

<template>
  <SheetPart :title="word('title')" :note="risk.evidence.length === 0 ? word('none') : null" flush>
    <template v-if="mayAdd" #acts>
      <div class="acts">
        <UiButton v-if="next && risk.evidence.length > 0 && !risk.is_proposal" variant="secondary" size="sm" @click="confirming = true">{{ t(`legal.risk.confirm.${next}`) }}</UiButton>
        <UiButton variant="secondary" size="sm" :loading="dialog.opening.value === 'evidence'" @click="add()">{{ word('add') }}</UiButton>
      </div>
    </template>
    <DataTable v-if="risk.evidence.length > 0" :columns="columns" :rows="risk.evidence">
      <template #cell-reference="{ row }"><NameCell :to="opens(row.document?.to)" :name="nameIn(named(row))" :under="[row.description && nameIn(row.description), row.affects.length > 0 && bearsOn(row)]" /></template>
      <template #cell-kind="{ value }">{{ t(`legal.risk.evidenceKind.${value}`) }}</template>
      <template #cell-provenance="{ value }">{{ t(`legal.risk.source.${value}`, {}, value) }}</template>
      <template #cell-content_digest="{ value }">
        <span v-if="value" class="mono" dir="ltr" :title="value">{{ value.slice(0, 12) }}</span>
        <span v-else class="under">{{ word('noFingerprint') }}</span>
      </template>
      <template #cell-recorded_at="{ row }">
        <bdi>{{ formatDate(row.recorded_at, locale) }}</bdi>
        <span v-if="row.recorded_by" class="under"><bdi>{{ row.recorded_by }}</bdi></span>
      </template>
    </DataTable>
    <div v-if="unprinted.length > 0" class="once"><ListNotes :notes="unprinted" /></div>

    <div v-if="tied.length > 0" class="tied">
      <h4 class="tied__name">{{ word('tied') }}</h4>
      <p class="under">{{ word('tiedNote') }}</p>
      <RowList :rows="tied" bare>
        <template v-if="mayAdd" #acts="{ row }">
          <UiButton v-if="row.to" size="sm" variant="ghost" :loading="dialog.opening.value === `paper-${row.key}`" @click="add(row.one)">{{ word('take') }}</UiButton>
        </template>
      </RowList>
    </div>
  </SheetPart>

  <LegalDialog :dialog="dialog" />
  <ActForm
    v-if="next"
    :open="confirming"
    :title="t(`legal.risk.confirm.${next}`)"
    :action="t(`legal.risk.confirm.${next}`)"
    :body="t(`legal.risk.confirm.${next}Intro`)"
    :fields="confirmFields"
    :send="(body) => api.confirm(risk.legal_entity_id, risk.id, { ...body, determination: next })"
    @close="confirming = false"
    @done="emit('changed')"
  />
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.under { display: block; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-3); }
.once { padding-block-end: var(--space-4); }
.tied { padding: var(--space-3) var(--table-inset) var(--space-4); }
.tied__name { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; }
</style>
