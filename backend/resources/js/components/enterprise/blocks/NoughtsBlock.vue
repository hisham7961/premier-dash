<script setup>
/* Figures that are all nought: named together in one line, what the server says of each of them under it, and those that are not known by their names with why. */
import { computed } from 'vue';
import NoteLine from '../../ui/NoteLine.vue';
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
/** What a figure means does not change with its being nought; that it counts no case is told with the nought. */
const COUNTS_NONE = /(?<![\d.,])0(?![.,]?\d)/;
const meant = computed(() => [...new Set(tiles.value.filter(({ value, note }) => isKnown(value) && note && !COUNTS_NONE.test(note)).map(({ label, note }) => isolateFigures(`${label}: ${note}`)))]);
/** All of them go along, so that a reason names what it is about. */
const unknown = computed(() => (tiles.value.every(({ value }) => isKnown(value)) ? [] : tiles.value).map(({ label, value }) => ({ label, metric: value })));
</script>

<template>
  <div class="noughts">
    <p class="noughts__all">{{ t('enterprise.ground.areNought', { names }) }} {{ says.map((one) => isolateFigures(sentenceOf(one, locale))).join(' ') }}</p>
    <NoteLine :notes="meant" />
    <WhyMissing v-if="unknown.length > 0" :figures="unknown" named />
  </div>
</template>

<style scoped>
.noughts { display: grid; gap: var(--space-2); }
.noughts__all { margin: 0; color: var(--text-2); font-size: var(--type-2); line-height: var(--leading-body); }
</style>
