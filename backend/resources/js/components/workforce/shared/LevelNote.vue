<script setup>
/* How far an employee may go by itself, one to four, with what the level means. No level lets anything out of the house. */
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    level: { type: Number, default: null },
    /** The level alone, where a row has no place for what it means. */
    short: { type: Boolean, default: false },
});

const { t } = useI18n();
const isKnown = computed(() => [1, 2, 3, 4].includes(props.level));
</script>

<template>
  <span class="level">
    <strong>{{ isKnown ? t(`workforce.parts.level.names.${level}`) : t('workforce.parts.level.unknown') }}</strong>
    <span v-if="isKnown && !short">{{ t(`workforce.parts.level.means.${level}`) }}</span>
  </span>
</template>

<style scoped>
.level { display: inline-grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.level strong { font-weight: 500; color: var(--text); }
</style>
