<script setup>
/* Every version of one paper, newest first. An older one keeps its file and its page. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Paper from '../Paper.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ document: { type: Object, required: true } });

const { t, locale } = useI18n();
const versions = computed(() => [...props.document.version_chain].reverse());
const nameOf = (version) => isolateFigures(t('legal.document.versions.name', { n: formatNumber(version.version, { locale: locale.value }) }));
</script>

<template>
  <Paper v-if="versions.length > 1" :title="t('legal.document.versions.title')">
    <ul class="versions">
      <li v-for="version in versions" :key="version.id">
        <span v-if="version.id === document.id" class="versions__here" aria-current="page">{{ nameOf(version) }}</span>
        <OpenableName v-else :to="{ name: 'legal.document', params: { document: version.id }, query: { entity: document.legal_entity_id } }">{{ nameOf(version) }}</OpenableName>
        <div class="versions__when">
          <div>{{ isolateFigures(t('legal.document.versions.added', { date: formatDate(version.recorded_at, locale) })) }}</div>
          <div v-if="version.id === document.id">{{ t('legal.document.versions.open') }}</div>
        </div>
      </li>
    </ul>
  </Paper>
</template>

<style scoped>
.versions { display: grid; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.versions li {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-1) var(--space-3);
    padding-block: var(--space-2);
    border-block-end: 1px solid var(--border);
}
.versions li:last-child { border-block-end: 0; }
.versions a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
.versions__here { font-weight: var(--weight-word); }
.versions__when { display: inline-flex; flex-wrap: wrap; gap: 0 var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
</style>
