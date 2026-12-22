<script setup>
/*
 * The words of an answer, a paragraph at a time, each statement with what it rests on.
 *
 * One without a source that holds it says so where it stands, and why. A place nobody has written yet is
 * drawn as an empty place, so that it is not read past.
 */
import { computed } from 'vue';
import SourceList from './SourceList.vue';
import StatusChip from '../../StatusChip.vue';
import { formatList } from '../../../lib/format.js';
import { gapText } from '../../../lib/letterWriting.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    paragraphs: { type: Array, required: true },
    entity: { type: Number, required: true },
    /** The language of the letter to read, which need not be the language of the page. */
    language: { type: String, required: true },
});

const { t, locale } = useI18n();

const shown = computed(() => props.paragraphs.map((paragraph) => {
    const own = props.language === 'ar' ? paragraph.text_ar : paragraph.text;

    return { ...paragraph, said: own ?? paragraph.text ?? paragraph.text_ar, elsewhere: !own };
}));
const why = (reason) => t(`legal.letter.reply.why.${reason.why}`, { figures: formatList(reason.figures ?? [], locale.value) });
</script>

<template>
  <div class="words">
    <template v-for="(paragraph, at) in shown" :key="at">
      <p v-if="paragraph.kind === 'gap'" class="gap">{{ gapText(paragraph, { t, locale }) }}</p>
      <div v-else class="para" :class="{ 'para--open': paragraph.supported === false }">
        <p class="para__text" dir="auto">{{ paragraph.said }}</p>
        <div v-if="paragraph.elsewhere || paragraph.supported !== null || paragraph.rests_on.length > 0" class="para__basis">
          <p v-if="paragraph.elsewhere">{{ t('legal.letter.reply.otherLanguage') }}</p>
          <StatusChip v-if="paragraph.supported === false" tone="warning" :label="t('legal.letter.reply.unsupportedMark')" />
          <p v-for="reason in paragraph.unsupported_because ?? []" :key="reason.why">{{ isolateFigures(why(reason)) }}</p>
          <SourceList v-if="paragraph.rests_on.length > 0" :sources="paragraph.rests_on" :entity="entity" />
        </div>
      </div>
    </template>
  </div>
</template>

<style scoped>
.words {
    container-type: inline-size;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.para, .gap { padding: 14px 16px; border-block-end: 1px solid var(--border); }
.words > :last-child { border-block-end: 0; }
.para { display: grid; gap: 8px 24px; }
.para__text { margin: 0; font-size: 15px; line-height: 1.85; color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.para__basis { display: grid; align-content: start; justify-items: start; gap: 6px; min-width: 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.para__basis p { margin: 0; }
.gap {
    margin: 0;
    font-size: 14px;
    line-height: 1.7;
    color: var(--warning-text);
    background: var(--surface-sunken);
}
/* The words of the letter in one column and their grounds beside them, so the letter still reads through. */
@container (min-width: 38rem) {
    .para { grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); }
}
</style>
