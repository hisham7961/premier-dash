<script setup>
/* What an employee learned in this office and in this office alone. */
import LineRows from '../shared/LineRows.vue';
import KnowledgeRow from '../memory/KnowledgeRow.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
const read = useWorkforceResource((ask) => ask('/knowledge', { layer: 'employee', deployment_id: props.one.id, per_page: 5 }));
</script>

<template>
  <WorkforceRegion :title="word('memory')" :resource="read" :is-empty="(answer) => answer.data.length === 0" :empty="word('memoryNone')">
    <LineRows><KnowledgeRow v-for="item in read.data.value.data" :key="item.id" :item="item" :stated="false" /></LineRows>
    <OpenableLink class="way" :to="{ path: '/workforce/memory', query: { layer: 'employee', deployment_id: one.id } }">{{ word('memoryAll') }}</OpenableLink>
  </WorkforceRegion>
</template>

<style scoped>
.known { margin: 0; padding: 0; list-style: none; }
.way { display: inline-flex; align-items: center; min-height: 44px; padding-inline: var(--table-inset, var(--space-4)); font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
