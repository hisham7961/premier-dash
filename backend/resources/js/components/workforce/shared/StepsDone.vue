<script setup>
/*
 * How far work is: a dot for each step, full where it is done, and the count in words. Where nobody has counted the
 * steps it says that and draws nothing, and where there are more than an eye takes in the words stand alone.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    done: { type: Number, default: null },
    known: { type: Number, default: null },
});

const { t, tn } = useI18n();
const isCounted = computed(() => props.done !== null && props.known !== null && props.known > 0);
/** More dots than this are not counted by looking. */
const MOST = 12;
const says = computed(() => {
    if (isCounted.value) return tn('workforce.parts.steps.of', props.known, { done: props.done });

    return props.done ? tn('workforce.parts.steps.done', props.done) : t('workforce.parts.steps.unknown');
});
</script>

<template>
  <span class="steps">
    <span v-if="isCounted && known <= MOST" class="steps__dots" aria-hidden="true"><i v-for="n in known" :key="n" :class="{ done: n <= done }" /></span>
    <span class="steps__says">{{ isolateFigures(says) }}</span>
  </span>
</template>

<style scoped>
.steps { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.steps__dots { display: inline-flex; flex-wrap: wrap; gap: var(--space-1); }
.steps__dots i { inline-size: 8px; block-size: 8px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1.5px var(--edge); }
.steps__dots .done { background: var(--text); box-shadow: none; }
.steps__says { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
