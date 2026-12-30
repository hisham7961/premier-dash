<script setup>
/* How many more there are than stand here, and the way to all of them. */
import OpenableLink from '../../legal/OpenableLink.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ rows: { type: Array, required: true }, count: { type: Number, required: true }, all: { type: [String, Object], default: null } });
const { t, tn } = useI18n();
</script>

<template>
  <p v-if="count > rows.length" class="more"><span>{{ isolateFigures(tn('workforce.ops.list.more', count - rows.length)) }}</span>{{ ' ' }}<OpenableLink v-if="all" :to="all">{{ t('workforce.ops.list.all') }}</OpenableLink></p>
</template>

<style scoped>
.more { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.more a { color: inherit; }
</style>
