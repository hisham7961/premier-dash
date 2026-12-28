<script setup>
/* One of the two documents of a dealing: which it is, whose, with whom, its day and what it comes to before tax. */
import OpenableName from '../OpenableName.vue';
import AmountCell from './AmountCell.vue';
import { formatDate } from '../../lib/format.js';
import { said } from '../../lib/consolidation.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** Null where the reader does not hold the company it belongs to. */
    document: { type: Object, default: null },
});

const { t, locale } = useI18n();
</script>

<template>
  <div v-if="document" class="document">
    <OpenableName :to="{ name: 'invoice', params: { id: document.id } }" class="document__name"><bdi>{{ document.name ?? t('consolidation.matches.noNumber') }}</bdi></OpenableName>
    <span><bdi>{{ document.company?.name }}</bdi></span>
    <span v-if="document.partner">{{ t('consolidation.matches.contact') }} <bdi>{{ document.partner }}</bdi></span>
    <span class="figures">{{ said(document.kind, locale) }}, {{ formatDate(document.on, locale) }}</span>
    <span class="document__amount"><AmountCell :metric="document.untaxed" /></span>
    <span v-if="document.reference" class="document__reference">{{ t('consolidation.matches.reference') }} <bdi>{{ document.reference }}</bdi></span>
  </div>
  <span v-else class="hidden">{{ t('consolidation.notYours') }}</span>
</template>

<style scoped>
.document { display: grid; gap: 0; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.document__name { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration: none; }
.document__name:hover { text-decoration: underline; }
.document__amount { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.document__reference { overflow-wrap: anywhere; }
.hidden { font-size: var(--type-1); color: var(--text-muted); }
</style>
