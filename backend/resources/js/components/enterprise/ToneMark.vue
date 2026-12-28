<script setup>
/* How something stands, beside what it is about: a shape that differs by itself, and its word for whoever hears the page. */
import { TONES } from '../../lib/enterprise/tones.js';
import { useI18n } from '../../i18n/index.js';
import UiIcon from '../UiIcon.vue';

defineProps({ tone: { type: String, default: null } });
const { t } = useI18n();
</script>

<template>
  <span v-if="TONES[tone]" class="tone" :class="`tone--${tone}`"><UiIcon :name="TONES[tone].mark" :size="14" /><span class="sr-only">{{ t(`enterprise.ground.tone.${tone}`) }}</span></span>
</template>

<style scoped>
.tone { flex: none; display: inline-grid; place-items: center; width: 1.375rem; height: 1.375rem; }
.tone--good { color: var(--good); }
.tone--watch { color: var(--watch); }
.tone--act { color: var(--critical); }
.tone--unknown { color: var(--text-3); }
</style>
