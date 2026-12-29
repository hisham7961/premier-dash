<script setup>
/* What a source is, as facts on the ground they are given, with its address on the web at the foot. */
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ key, label, value, note? }]`; a fact with nothing to say is left out. */
    facts: { type: Array, required: true },
    url: { type: String, default: null },
});
const { t } = useI18n();
/** A link only for an address a browser opens as a page. */
const opens = computed(() => /^https?:\/\//i.test(props.url ?? ''));
</script>

<template>
  <dl class="facts">
    <div v-for="fact in facts.filter(({ value }) => value)" :key="fact.key">
      <dt>{{ fact.label }}</dt>
      <dd><bdi>{{ fact.value }}</bdi><div v-if="fact.note" class="facts__note"><bdi>{{ fact.note }}</bdi></div></dd>
    </div>
    <div v-if="url" class="facts__address">
      <dt>{{ t('legal.source.address') }}</dt>
      <dd><a v-if="opens" :href="url" target="_blank" rel="noopener noreferrer" dir="ltr">{{ url }}</a><bdi v-else dir="ltr">{{ url }}</bdi></dd>
    </div>
  </dl>
</template>

<style scoped>
.facts { display: grid; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.facts div { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-3); }
.facts dd { display: grid; margin: 0; min-width: 0; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.facts__note { font-weight: var(--weight-text); }
.facts a { justify-self: start; color: inherit; text-decoration-line: underline; }
.facts__address { margin-block-start: var(--space-2); }
</style>
