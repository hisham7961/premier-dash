<script setup>
/*
 * What happened to a letter and to the answers to it, newest first, under the day that comes next.
 *
 * What an authority is said to have done carries what shows it.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Paper from '../Paper.vue';
import { answerBy, inLanguage, named } from '../../../lib/legalWords.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ letter: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);

const next = computed(() => {
    const deadline = props.letter.next_deadline?.deadline;
    if (!deadline?.on) return null;

    const { text, tone } = answerBy(deadline, { t, tn });

    return { on: day(deadline.on), text, tone };
});

const ours = (event) => props.letter.letters.find((other) => other.id === event.correspondence_id)?.direction === 'outgoing';

function said(event) {
    const title = props.letter.masked ? t('legal.letter.timeline.withheld') : named(inLanguage(locale.value, event.title, event.title_ar));

    if (event.kind === 'moved') return t(`legal.letter.timeline.moved.${event.to === 'received' && ours(event) ? 'received_ours' : event.to}`);
    if (event.kind === 'deadline_settled') return event.on ? t('legal.letter.timeline.deadline_settled', { date: day(event.on) }) : t('legal.letter.timeline.deadline_none');

    return t(`legal.letter.timeline.${event.kind}`, { title, n: formatNumber(event.version, { locale: locale.value }) }, '') || t('legal.letter.timeline.other');
}

/** What shows it: a paper to open, or a receipt by its number. */
function proof(event) {
    if (event.proof_kind === 'document') return { words: t('legal.letter.proof.kind.document'), to: event.proof_document_id && { name: 'legal.document', params: { document: event.proof_document_id }, query: { entity: props.letter.legal_entity_id } } };
    if (event.proof_kind !== 'reference') return null;

    return { words: props.letter.masked ? t('legal.letter.proof.reference') : t('legal.letter.proof.kind.reference', { reference: named(event.proof_reference), party: named(event.proof_party) }) };
}

const events = computed(() => props.letter.timeline.map((event, at) => ({
    key: `${event.kind}-${event.correspondence_id}-${at}`,
    said: said(event),
    by: event.by ?? t('legal.letter.timeline.byItself'),
    at: event.at ? formatDateTime(event.at, locale.value) : null,
    proof: event.kind === 'moved' ? proof(event) : null,
    note: props.letter.masked ? null : event.note ?? null,
})).reverse());
</script>

<template>
  <Paper :title="t('legal.letter.timeline.title')">
    <ol class="line">
      <li v-if="next" class="line__next">
        <p class="line__said">{{ t('legal.letter.thread.next') }}</p>
        <div class="line__more">
          <div class="figures">{{ isolateFigures(next.on) }}</div>
          <div class="figures" :class="next.tone ? `tone--${next.tone}` : null">{{ isolateFigures(next.text) }}</div>
        </div>
      </li>
      <li v-for="event in events" :key="event.key">
        <p class="line__said">{{ isolateFigures(event.said) }}</p>
        <div class="line__more">
          <div v-if="event.at" class="figures">{{ isolateFigures(event.at) }}</div>
          <div><bdi>{{ event.by }}</bdi></div>
          <div v-if="event.proof">
            <OpenableName v-if="event.proof.to" :to="event.proof.to">{{ event.proof.words }}</OpenableName>
            <template v-else>{{ isolateFigures(event.proof.words) }}</template>
          </div>
        </div>
        <p v-if="event.note" class="line__note"><bdi>{{ event.note }}</bdi></p>
      </li>
    </ol>
  </Paper>
</template>

<style scoped>
.line { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.line li { position: relative; padding-block-end: var(--space-4); padding-inline-start: var(--space-5); }
.line li:last-child { padding-block-end: 0; }
.line li::before {
    content: '';
    position: absolute;
    inset-block-start: 7px;
    inset-inline-start: 0;
    width: 9px;
    height: 9px;
    border: 2px solid var(--border-strong);
    border-radius: var(--corner-pill);
    background: var(--surface);
}
.line li:not(:last-child)::after {
    content: '';
    position: absolute;
    inset-block: 20px -4px;
    inset-inline-start: 4px;
    border-inline-start: 1px solid var(--border-strong);
}
/* What has not happened yet is a filled mark, so it is told from the past without its colour. */
.line .line__next::before { border-color: var(--brand-500); background: var(--brand-500); }
.line p { margin: 0; }
.line__said { font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); overflow-wrap: anywhere; }
.line__more { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.line__more a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
.line__note { overflow-wrap: anywhere; }
.tone--danger { font-weight: var(--weight-word); color: var(--danger-text); }
.tone--warning { font-weight: var(--weight-word); color: var(--warning-text); }
</style>
