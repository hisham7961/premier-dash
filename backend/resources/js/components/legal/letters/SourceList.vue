<script setup>
/* What one statement rests on: a paper and its words, a rule, or the letter being answered. */
import OpenableName from '../../OpenableName.vue';
import QuoteText from '../QuoteText.vue';
import { isolateFigures } from '../../figureText.js';
import { sourceName } from '../../../lib/letterWriting.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    sources: { type: Array, required: true },
    entity: { type: Number, required: true },
});

const { t, locale } = useI18n();
const placeIn = (one) => ({ quote: one.quote ?? null, cited_page: one.page ?? null, cited_line: one.line ?? null });
</script>

<template>
  <ul class="sources">
    <li v-for="(one, at) in sources" :key="at">
      <div class="sources__what">
        <OpenableName v-if="one.document_id && !one.withheld" class="sources__name" :to="{ name: 'legal.document', params: { document: one.document_id }, query: { entity } }">{{ isolateFigures(sourceName(one, { t, locale })) }}</OpenableName>
        <p v-else class="sources__name">{{ isolateFigures(sourceName(one, { t, locale })) }}</p>
        <QuoteText v-if="one.quote" :passage="placeIn(one)" />
      </div>
      <slot name="acts" :at="at" />
    </li>
  </ul>
</template>

<style scoped>
.sources { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.sources li { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-2); }
.sources__what { min-width: 0; }
.sources__name { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
a.sources__name { color: var(--brand-ink); }
</style>
