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
.tone {
    flex: none;
    display: inline-grid;
    place-items: center;
    width: 1.375rem;
    height: 1.375rem;
    border-radius: var(--radius-sm);
    font-size: var(--type-0);
    font-weight: 500;
    line-height: var(--leading-tight);
}
.tone--good { color: var(--positive-text); background: var(--positive-tint); }
.tone--watch { color: var(--warning-text); background: var(--warning-tint); }
.tone--act { color: var(--danger-text); background: var(--danger-tint); }
.tone--unknown { color: var(--neutral-text); background: var(--neutral-tint); }
</style>
