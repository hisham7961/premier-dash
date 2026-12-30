<script setup>
/*
 * What one duty rests on: every piece put forward, who decided on it, and whether it still proves
 * anything today.
 *
 * A piece on record is never edited. Correcting it records a new version, and the old one stays.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import EvidencePiece from './EvidencePiece.vue';
import SheetPart from '../../layout/SheetPart.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { duties as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { amountText } from '../../../lib/agreements.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { UNCHOSEN } from '../../../lib/formFields.js';
import { comma, inOneLine, lastsFor, optionsOf, said } from '../../../lib/legalDuty.js';
import { titleOf } from '../../../lib/legalWords.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    duty: { type: Object, required: true },
    /** `meta` of the same answer: which kinds, origins and claims there are. */
    meta: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();

/** A duty that is not met waits for the proof of it, so recording one is the act of the page until a piece waits for its decision. */
const isNext = computed(() => !['compliant', 'not_applicable'].includes(props.duty.status.status) && !props.duty.evidence.some(({ review_state: state }) => state === 'awaiting'));

/** What can still be done with a piece, by what became of it. */
function actsOn(row) {
    if (row.review_state === 'awaiting') return ['accept', 'reject'];
    if (row.review_state !== 'accepted') return [];

    return row.legal_hold ? ['release'] : ['replace', 'withdraw', 'hold'];
}

/* ── Recording and correcting ──────────────────────────────────────────────────────────── */

const { paper } = useChoices();

/** The piece being corrected, whose words the form opens with. */
const replacing = ref(null);
/** Why some payments and bills are not offered to this reader, as the server says it. */
const leftOut = ref(null);

const isRecord = (value) => !['', null, undefined, UNCHOSEN].includes(value);
/** The paper or the entry chosen gives the piece its name, so that nobody has to type one. */
const namesItself = (values) => isRecord(values.legal_document_id) || (values.kind === 'transaction' && isRecord(values.transaction));

const entryName = (entry) => entry.number ?? t(`legal.duty.evidence.entryKind.${entry.what}`);

async function findEntry(words) {
    const { data, meta } = await api.transactions(props.duty.id, words);
    leftOut.value = said(meta.left_out, locale.value);

    return data.map((entry) => ({
        value: `${entry.what}:${entry.id}`,
        label: entryName(entry),
        note: inOneLine([entry.party, entry.on && formatDate(entry.on, locale.value), amountText(entry.amount, locale.value)], locale.value),
    }));
}

const fields = computed(() => {
    const document = replacing.value?.document;
    const entry = replacing.value?.transaction;
    const reference = { key: 'reference', type: 'text', label: t('legal.duty.evidence.reference'), wide: true };

    return [
        { key: 'kind', type: 'choice', label: t('legal.duty.evidence.kind'), options: optionsOf(props.meta.evidence_kinds.filter((kind) => kind !== 'source_version'), t, 'legal.duty.evidenceKind'), required: true },
        { key: 'shows', type: 'choice', label: t('legal.duty.evidence.shows'), options: optionsOf(props.meta.evidence_shows, t, 'legal.duty.evidenceShows'), start: 'fulfilment', required: true },
        {
            key: 'transaction',
            type: 'pick',
            label: t('legal.duty.evidence.entry'),
            hint: [t('legal.duty.evidence.entryHint'), leftOut.value].filter(Boolean).join(' '),
            search: findEntry,
            options: entry && !entry.withheld ? [{ value: `${entry.what}:${entry.id}`, label: entryName(entry) }] : [],
            when: ({ kind }) => kind === 'transaction',
        },
        paper(props.duty.legal_entity_id, {
            label: t('legal.duty.evidence.paper'),
            hint: t('legal.duty.evidence.paperHint'),
            options: document && !document.withheld ? [{ value: document.id, label: titleOf(document, locale.value) ?? t('legal.duty.evidence.paperNumber', { n: document.id }) }] : [],
        }),
        { ...reference, hint: t('legal.duty.evidence.referenceHint'), required: true, when: (values) => !namesItself(values) },
        { ...reference, hint: t('legal.duty.evidence.referenceLeft'), when: namesItself },
        { key: 'description', type: 'long', label: t('legal.duty.evidence.says') },
        { key: 'occurred_on', type: 'date', label: t('legal.duty.evidence.on') },
        { key: 'valid_until', type: 'date', label: t('legal.duty.evidence.until') },
        { key: 'provenance', type: 'choice', label: t('legal.duty.evidence.source'), options: optionsOf(props.meta.evidence_provenances.filter((source) => source !== 'ai_extracted'), t, 'legal.duty.provenance'), start: 'observed', required: true },
    ];
});

/** What a piece is called where it is acted on: its own words, or the entry or the paper it names. */
function nameOf(row) {
    const { transaction: entry, document } = row;
    const named = row.reference_is_a_number ? (entry && !entry.withheld && entryName(entry)) || (document && !document.withheld && titleOf(document, locale.value)) : null;

    return asWritten(named || row.reference);
}
const kindOf = (row) => inOneLine([t(`legal.duty.evidenceKind.${row.kind}`), `${t('legal.duty.evidence.shows')}: ${t(`legal.duty.evidenceShows.${row.shows}`)}`], locale.value);

const recording = ref(false);

/** What the form opens with. A name nobody typed is not offered as one: another paper would keep it. */
const held = computed(() => {
    const row = replacing.value;
    if (!row) return {};
    const { transaction: entry } = row;

    return {
        ...row,
        reference: row.reference_is_a_number ? '' : row.reference,
        transaction: entry && !entry.withheld ? `${entry.what}:${entry.id}` : '',
    };
});

/** Correcting it cannot carry over what this reader may not open, and that is said before they do. */
const loses = computed(() => Boolean(replacing.value?.document?.withheld || replacing.value?.transaction?.withheld));

function send({ transaction, ...body }) {
    const [what, id] = transaction ? transaction.split(':') : [];

    return api.addEvidence(props.duty.id, {
        ...body,
        ...(what ? { transaction: { what, id: Number(id) } } : {}),
        ...(replacing.value ? { replaces_id: replacing.value.id } : {}),
    });
}

function start(row = null) {
    replacing.value = row;
    recording.value = true;
}

/* ── Deciding on one ───────────────────────────────────────────────────────────────────── */

const deciding = ref(null);
const NEEDS_REASON = ['reject', 'withdraw', 'hold', 'release'];

const decision = computed(() => {
    const act = deciding.value?.act;
    if (!act) return null;

    return {
        title: t(`legal.duty.evidence.${act}`),
        body: ['accept', 'withdraw', 'hold'].includes(act) ? t(`legal.duty.evidence.${act}Body`) : null,
        danger: act === 'withdraw',
        fields: NEEDS_REASON.includes(act)
            ? [{ key: 'reason', type: 'long', label: t('legal.duty.evidence.reason'), required: true }]
            : [{ key: 'note', type: 'long', label: t('legal.duty.evidence.note') }],
    };
});

function decide(act, row) {
    if (act === 'replace') start(row);
    else deciding.value = { act, row };
}
</script>

<template>
  <SheetPart :title="t('legal.duty.evidence.title')" :note="duty.evidence.length === 0 ? t('legal.duty.evidence.none') : null">
    <template v-if="mayWrite && duty.lifecycle_state !== 'closed'" #acts>
      <UiButton :variant="isNext ? 'primary' : 'secondary'" size="sm" @click="start()">{{ t('legal.duty.evidence.add') }}</UiButton>
    </template>
    <ul v-if="duty.evidence.length > 0" class="pieces">
      <li v-for="row in duty.evidence" :key="row.id" class="piece">
        <div class="piece__is">
          <EvidencePiece :piece="row" :entity="duty.legal_entity_id" />
          <span class="quiet">{{ t('legal.duty.evidence.shows') }}: {{ t(`legal.duty.evidenceShows.${row.shows}`) }}</span>
        </div>
        <div class="piece__worth">
          <StatusChip v-if="row.freshness.running_out && row.standing.code === 'stands'" tone="warning" :label="lastsFor(row.freshness, { t, tn })" />
          <span>{{ said(row.standing, locale) }}</span>
          <span v-if="row.reviewed_by" class="quiet">
            {{ isolateFigures(t('legal.duty.evidence.decidedBy', { name: asWritten(row.reviewed_by), date: formatDate(row.reviewed_at, locale) })) }}<template v-if="row.accepted_by_its_recorder">{{ comma(locale) }}{{ t('legal.duty.evidence.sameHand') }}</template>
          </span>
          <span v-else class="quiet">{{ isolateFigures(t('legal.duty.evidence.recordedBy', { name: asWritten(row.recorded_by), date: formatDate(row.recorded_at, locale) })) }}</span>
          <span v-if="row.legal_hold" class="quiet">{{ t('legal.duty.evidence.held', { reason: asWritten(row.legal_hold_reason) }) }}</span>
        </div>
        <p v-if="row.occurred_on" class="piece__on"><span class="quiet">{{ t('legal.duty.evidence.on') }}</span><bdi>{{ formatDate(row.occurred_on, locale) }}</bdi></p>
        <div v-if="mayWrite && actsOn(row).length > 0" class="piece__acts">
          <UiButton v-for="act in actsOn(row)" :key="act" :variant="act === 'accept' ? 'primary' : 'ghost'" size="sm" :aria-label="t('legal.inbox.stepOn', { step: t(`legal.duty.evidence.${act}`), what: nameOf(row) })" @click="decide(act, row)">{{ t(`legal.duty.evidence.${act}`) }}</UiButton>
        </div>
      </li>
    </ul>

    <ActForm
      :open="recording"
      :title="t(replacing ? 'legal.duty.evidence.replace' : 'legal.duty.evidence.add')"
      :about="replacing ? nameOf(replacing) : null"
      :action="t('legal.duty.evidence.save')"
      :body="replacing ? [t('legal.duty.evidence.replaceBody'), loses && t('legal.duty.evidence.replaceLoses')].filter(Boolean).join(' ') : null"
      :fields="fields"
      :held="held"
      :send="send"
      @close="recording = false"
      @done="emit('changed')"
    />
    <ActForm
      v-if="decision"
      open
      :title="decision.title"
      :about="nameOf(deciding.row)"
      :note="kindOf(deciding.row)"
      :action="decision.title"
      :body="decision.body"
      :danger="decision.danger"
      :fields="decision.fields"
      :send="(body) => api.decideEvidence(duty.id, deciding.row.id, deciding.act, body)"
      @close="deciding = null"
      @done="emit('changed')"
    />
  </SheetPart>
</template>

<style scoped>
.pieces { container-type: inline-size; display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.piece { display: grid; gap: var(--space-2) var(--space-5); }
.piece > * { min-width: 0; }
.piece__worth { display: grid; justify-items: start; align-content: start; line-height: var(--leading-body); }
.piece__on { display: grid; align-content: start; margin: 0; white-space: nowrap; line-height: var(--leading-body); }
.piece__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); grid-column: 1 / -1; }
.quiet { display: block; font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-3); }
@container (min-width: 38rem) { .piece { grid-template-columns: minmax(0, 3fr) minmax(0, 3fr) auto; } }
</style>
