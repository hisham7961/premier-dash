<script setup>
/* The papers of one kind by name, each with what it holds, on a block of the first window. */
import OpenableName from '../../OpenableName.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ /** `{ kind, rows: [{ key, name, to, followed, about, state }] }` */ kind: { type: Object, required: true } });
const { t } = useI18n();
</script>

<template>
  <p class="about">{{ t(`legal.filing.reports.kinds.${kind.kind}.body`) }}</p>
  <ul class="names">
    <li v-for="row in kind.rows" :key="row.key">
      <OpenableName :to="row.to" @click="row.followed"><bdi>{{ row.name }}</bdi></OpenableName> <b v-if="row.state">{{ row.state }}</b>
      <p v-for="line in row.about" :key="line">{{ line }}</p>
    </li>
  </ul>
</template>

<style scoped>
.about { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.names { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.names li { padding-block: var(--space-2); }
.names li + li { border-block-start: 1px solid color-mix(in srgb, currentcolor 22%, transparent); }
.names :deep(a) { font-size: var(--type-2); font-weight: var(--weight-name); color: inherit; }
.names p { margin: 0; }
</style>
