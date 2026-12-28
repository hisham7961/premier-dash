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
      <div v-for="side in sides" :key="side" class="request__subject"><dt>{{ t('legal.letter.form.subject') }}</dt><dd dir="auto">{{ subjects[side] }}</dd></div>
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
.request { display: grid; gap: var(--space-2); container-type: inline-size; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.request p { margin: 0; }
.request h3 { margin: var(--space-2) 0 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.request__head { display: grid; gap: var(--space-1); margin: 0; }
.request__head > div { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.request__head dt { color: var(--text-muted); }
.request__head dd { margin: 0; font-weight: 500; overflow-wrap: anywhere; }
.pair { display: grid; gap: var(--space-2) var(--space-4); padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.pair:last-of-type { border-block-end: 0; }
.pair p { white-space: pre-line; overflow-wrap: anywhere; }
.pair__mark { justify-self: start; }
.quiet { color: var(--text-muted); }
.open { font-weight: 500; color: var(--warning-text); }
.request ul { margin: 0; padding: 0; list-style: none; }
.request a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
@container (min-width: 34rem) {
    .pair { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .pair__mark { grid-column: 1 / -1; }
}
</style>
