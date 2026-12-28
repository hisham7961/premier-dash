<script setup>
/* How much of what counts is known: a bar with its share in words. An unknown share is no nought. */
import { computed } from 'vue';
import ProgressBar from '../ProgressBar.vue';
import { isolateFigures } from '../figureText.js';
import { shareOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** Out of a hundred, or null. */
    percent: { type: [String, Number], default: null },
    /** In words alone, beside a score or a count: a bar under a figure would be read as that figure. */
    plain: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const share = computed(() => shareOf(props.percent, locale.value));
const says = computed(() => (share.value === null ? t('strategy.parts.coverage.unknown') : t('strategy.parts.coverage.says', { share: share.value })));
</script>

<template>
  <div class="cover">
    <ProgressBar v-if="share !== null && !plain" :percent="percent" :height="6" aria-hidden="true" />
    <p>{{ isolateFigures(says) }}</p>
  </div>
</template>

<style scoped>
.cover { display: grid; gap: var(--space-1); max-width: 24rem; }
.cover p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
