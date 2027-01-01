<script setup>
/* Figures that are all nought: named together in one line, each the way to its rows, what the server says of each of them and what it was before under it, and those that are not known or are an estimate by their names with why. */
import { computed } from 'vue';
import NoteLine from '../../ui/NoteLine.vue';
import OpenableName from '../../OpenableName.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList } from '../../../lib/format.js';
import { decimalSign } from '../../../lib/money.js';
import { isAvailable } from '../../../lib/metric.js';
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
const noughts = computed(() => tiles.value.filter(({ value, label }, at, all) => isKnown(value) && all.findIndex((one) => one.label === label && isKnown(one.value)) === at));
/** The sentence in pieces, each name in it with the way the server gives it. */
const line = computed(() => {
    let rest = t('enterprise.ground.areNought', { names: formatList(noughts.value.map(({ label }) => label), locale.value) });
    const pieces = noughts.value.flatMap(({ label, link }) => {
        const at = rest.indexOf(label);
        const own = [{ text: rest.slice(0, at), to: null }, { text: label, to: link ?? null }];
        rest = rest.slice(at + label.length);

        return own;
    });

    return [...pieces, { text: rest, to: null }];
});
/** What a figure means does not change with its being nought; that it counts no case is told with the nought. */
const COUNTS_NONE = /(?<![\d.,])0(?![.,]?\d)/;
/** That it is nought of so many that were looked at is more than the nought says. */
const saysNoMore = (note) => COUNTS_NONE.test(note) && !/[1-9]/.test(note);
const meant = computed(() => [...new Set(tiles.value.filter(({ value, note }) => isKnown(value) && note && !saysNoMore(note)).map(({ label, note }) => isolateFigures(`${label}: ${note}`)))]);
/** What is nought now and was not before. */
const fell = computed(() => props.block.tiles.filter(({ value, before }) => isKnown(value) && isAvailable(before) && decimalSign(before.value) !== 0).map(read)
    .map(({ label, before, moved }) => isolateFigures(`${label}: ${[before, moved].filter(Boolean).join(t('enterprise.ground.apart'))}`)));
/** All of them go along, so that a reason names what it is about. */
const unknown = computed(() => (tiles.value.every(({ value }) => value?.state === 'ok') ? [] : tiles.value).map(({ label, value }) => ({ label, metric: value })));
</script>

<template>
  <div class="noughts">
    <p class="noughts__all"><template v-for="(piece, at) in line" :key="at"><OpenableName v-if="piece.to" :to="piece.to">{{ piece.text }}</OpenableName><template v-else>{{ piece.text }}</template></template> {{ says.filter(Boolean).map((one) => isolateFigures(sentenceOf(one, locale))).join(' ') }}</p>
    <NoteLine :notes="[...fell, ...meant]" />
    <WhyMissing v-if="unknown.length > 0" :figures="unknown" named />
  </div>
</template>

<style scoped>
.noughts { display: grid; gap: var(--space-2); }
.noughts__all { margin: 0; color: var(--text-2); font-size: var(--type-2); line-height: var(--leading-body); }
</style>
