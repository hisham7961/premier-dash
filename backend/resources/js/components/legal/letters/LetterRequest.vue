<script setup>
/*
 * The letter somebody was asked to approve, exactly as the request holds it: who it is for, its
 * words in both languages, and what goes with it.
 *
 * Both languages are shown at once, because both are approved at once.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf } from '../../../lib/legalWords.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The payload of the request, as the server sent it. */
    payload: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const words = useLegalVocabulary();
words.ensure('letters', 'authorities');

const to = computed(() => nameOf((words.read('authorities') ?? []).find((row) => row.id === props.payload.authority_id), locale.value));
const number = (value) => formatNumber(value, { locale: locale.value });
const sides = computed(() => (locale.value === 'ar' ? ['ar', 'en'] : ['en', 'ar']));
const subjects = computed(() => ({ en: props.payload.subject, ar: props.payload.subject_ar }));
</script>

<template>
  <div class="request">
    <dl class="request__head">
      <div v-if="to"><dt>{{ t('legal.letter.approval.to') }}</dt><dd><bdi>{{ to }}</bdi></dd></div>
      <div v-if="payload.authority_reference"><dt>{{ t('legal.letter.form.number') }}</dt><dd><bdi>{{ payload.authority_reference }}</bdi></dd></div>
      <div><dt>{{ t('legal.letter.form.subject') }}</dt><dd v-for="side in sides" :key="side"><bdi>{{ subjects[side] }}</bdi></dd></div>
    </dl>

    <h3>{{ t('legal.letter.approval.words') }}</h3>
    <p v-if="!payload.text" class="quiet">{{ t('legal.letter.approval.noWords') }}</p>
    <template v-else>
      <p v-if="payload.text.unsupported > 0" class="open">{{ isolateFigures(tn('legal.letter.reply.unsupported', payload.text.unsupported)) }}</p>
      <div v-for="(paragraph, at) in payload.text.paragraphs" :key="at" class="pair">
        <p v-for="side in sides.filter((one) => paragraph[one])" :key="side" :dir="side === 'ar' ? 'rtl' : 'ltr'">{{ paragraph[side] }}</p>
        <StatusChip v-if="paragraph.supported === false" class="pair__mark" tone="warning" :label="t('legal.letter.reply.unsupportedMark')" />
      </div>
    </template>

    <h3>{{ t('legal.letter.approval.enclosures') }}</h3>
    <p v-if="payload.attachments.length === 0" class="quiet">{{ t('legal.letter.approval.noEnclosures') }}</p>
    <ul v-else>
      <li v-for="paper in payload.attachments" :key="paper.document_id">
        <OpenableName :to="{ name: 'legal.document', params: { document: paper.document_id }, query: { entity: payload.legal_entity_id } }">{{ isolateFigures(t('legal.letter.approval.enclosure', { id: number(paper.document_id), version: number(paper.version) })) }}</OpenableName>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.request { display: grid; gap: var(--space-3); container-type: inline-size; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.request p { margin: 0; }
.request h3 { margin: var(--space-3) 0 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-3); }
/* Who it goes to, their number and what it is about, each at one edge; the subject in both languages is one matter. */
.request__head { display: grid; grid-template-columns: fit-content(40%) minmax(0, 1fr); align-items: baseline; gap: var(--space-1) var(--space-4); margin: 0; }
.request__head > div { display: contents; }
.request__head dt { font-size: var(--type-1); color: var(--text-3); }
.request__head dd { grid-column: 2; margin: 0; font-weight: var(--weight-word); overflow-wrap: anywhere; }
/* The two languages of one paragraph begin on one line, and room parts it from the next. */
.pair { display: grid; gap: var(--space-2) var(--space-6); }
.pair p { white-space: pre-line; overflow-wrap: anywhere; }
.pair__mark { justify-self: start; }
.quiet { color: var(--text-2); }
.open { font-weight: var(--weight-word); color: var(--watch); }
.request ul { margin: 0; padding: 0; list-style: none; }
@container (min-width: 34rem) {
    .pair { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .pair + .pair { margin-block-start: var(--space-2); }
    .pair__mark { grid-column: 1 / -1; }
}
</style>
