<script setup>
/* What a part of the record still lacks, by name: one line for each reason, with everything it holds for. */
import { computed } from 'vue';
import { formatList } from '../../../lib/format.js';
import { lacking } from '../../../lib/entityWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ findings: { type: Array, required: true } });

const { locale } = useI18n();
const lines = computed(() => lacking(props.findings.filter(({ state }) => state !== 'healthy'), locale.value));
</script>

<template>
  <ul class="lacks">
    <li v-for="line in lines" :key="line.key" class="lacks__line">
      <span class="lacks__names">{{ formatList(line.names, locale) }}</span>
      <span class="lacks__why">{{ line.why }}</span>
    </li>
  </ul>
</template>

<style scoped>
.lacks { display: grid; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.lacks__line { padding-block: var(--space-2); border-block-end: 1px solid var(--border); }
.lacks__line:last-child { border-block-end: 0; }
.lacks__names { display: block; font-weight: var(--weight-word); color: var(--text); }
.lacks__why { color: var(--text-muted); }
</style>
