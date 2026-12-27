<script setup>
/*
 * Words copied from a paper, and where in it they stand. Always a quotation, never an instruction.
 *
 * Words withheld from this reader are said to be withheld once, above the list they belong to, and
 * each row still says where in the paper it was found. A paper read from a picture carries a mark
 * where a figure could not be read, and the mark is explained beside the words that carry it.
 */
import { computed } from 'vue';
import { isolateFigures } from '../figureText.js';
import { placeOf } from '../../lib/legalWords.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `{ quote, quote_withheld, cited_page, cited_line, cited_section }`. */
    passage: { type: Object, required: true },
});

const { t } = useI18n();
const about = computed(() => [
    placeOf(props.passage, t),
    props.passage.quote?.includes('[?]') && t('legal.document.leftOut'),
].filter(Boolean).join('. '));
</script>

<template>
  <figure class="quote">
    <blockquote v-if="passage.quote" dir="auto">{{ passage.quote }}</blockquote>
    <figcaption v-if="about">{{ isolateFigures(about) }}</figcaption>
  </figure>
</template>

<style scoped>
.quote { margin: 0; }
.quote blockquote {
    margin: 0;
    padding-inline-start: var(--space-3);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text);
    overflow-wrap: anywhere;
    border-inline-start: 2px solid var(--border-strong);
}
.quote figcaption { margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
</style>
