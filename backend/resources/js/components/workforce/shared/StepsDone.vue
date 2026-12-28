<script setup>
/* How far work is: the steps done of the steps that are known. Where nobody has counted them it says that, and never guesses a share. */
import { computed } from 'vue';
import ProgressBar from '../../ProgressBar.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    done: { type: Number, default: null },
    known: { type: Number, default: null },
});

const { t, tn } = useI18n();
const isCounted = computed(() => props.done !== null && props.known !== null && props.known > 0);
const says = computed(() => {
    if (isCounted.value) return tn('workforce.parts.steps.of', props.known, { done: props.done });

    return props.done ? tn('workforce.parts.steps.done', props.done) : t('workforce.parts.steps.unknown');
});
</script>

<template>
  <span class="steps">
    <ProgressBar v-if="isCounted" :percent="(done / known) * 100" :height="6" aria-hidden="true" />
    <span class="steps__says">{{ isolateFigures(says) }}</span>
  </span>
</template>

<style scoped>
.steps { display: grid; gap: var(--space-1); min-width: 96px; max-width: 220px; }
.steps__says { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
