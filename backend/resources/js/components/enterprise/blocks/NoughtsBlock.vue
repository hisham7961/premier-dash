<script setup>
/* Figures that are all nought: named together in one line, and those that are not known with why. */
import { computed } from 'vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList } from '../../../lib/format.js';
import { isKnown } from '../../../lib/enterprise/composition.js';
import { useI18n } from '../../../i18n/index.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useTiles } from '../../../composables/useTiles.js';

const props = defineProps({
    block: { type: Object, required: true },
    /** What the server says besides, a sentence each. */
    says: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const { read } = useTiles();
const tiles = computed(() => props.block.tiles.map(read));
const names = computed(() => formatList([...new Set(tiles.value.filter(({ value }) => isKnown(value)).map(({ label }) => label))], locale.value));
/** All of them go along, so that a reason names what it is about. */
const unknown = computed(() => (tiles.value.every(({ value }) => isKnown(value)) ? [] : tiles.value).map(({ label, value }) => ({ label, metric: value })));
</script>

<template>
  <div class="noughts">
    <p class="noughts__all">{{ t('enterprise.ground.areNought', { names }) }} {{ says.map((one) => isolateFigures(sentenceOf(one, locale))).join(' ') }}</p>
    <WhyMissing v-if="unknown.length > 0" :figures="unknown" />
  </div>
</template>

<style scoped>
.noughts { display: grid; gap: var(--space-2); }
.noughts__all { margin: 0; color: var(--text-2); font-size: var(--type-2); line-height: var(--leading-body); }
</style>
