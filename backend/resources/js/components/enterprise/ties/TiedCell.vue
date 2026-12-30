<script setup>
/*
 * One kind of record in one currency: a length of the money, whole as far as it is tied to something, hatched where it is not yet, and an
 * empty outline where nothing could tie it. The lengths are shares of the records, for these may be counted, and the amounts are the
 * server's own, each in its currency. What cannot be tied, and why, is told by the page.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import ViewFigure from '../ViewFigure.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    hue: { type: String, default: 'teal' },
});
const { t, tn, locale } = useI18n();
const count = (value) => formatNumber(value, { locale: locale.value });
const parts = computed(() => [
    { key: 'tied', look: 'full', n: props.one.tied },
    { key: 'open', look: 'open', n: props.one.count - props.one.tied - props.one.cannot },
    { key: 'cannot', look: 'empty', n: props.one.cannot },
].filter(({ n }) => n > 0));
const open = computed(() => parts.value.find(({ key }) => key === 'open')?.n ?? 0);
const isWhole = computed(() => props.one.tied === props.one.count);
</script>

<template>
  <div class="tied">
    <span class="tied__band" aria-hidden="true">
      <Stretch v-for="part in parts" :key="part.key" :look="part.look" :hue="hue" :round="6" class="tied__part" :style="{ flexGrow: part.n }" />
    </span>
    <p v-if="one.tied_amount" class="tied__sum"><ViewFigure :metric="one.tied_amount" /></p>
    <p v-if="!isWhole && one.amount" class="tied__of">{{ t('enterprise.ties.ofAll') }} <ViewFigure :metric="one.amount" /></p>
    <p class="tied__of">{{ isolateFigures(isWhole ? tn('enterprise.ties.allTied', one.count) : t('enterprise.ties.tiedOf', { tied: count(one.tied), all: count(one.count) })) }}</p>
    <p v-if="open > 0" class="tied__open">{{ isolateFigures(tn('enterprise.ties.notYetTied', open)) }}</p>
    <p v-if="one.asked > 0" class="tied__open">{{ isolateFigures(tn('enterprise.ties.askedTied', one.asked)) }}</p>
  </div>
</template>

<style scoped>
.tied { display: grid; align-content: start; min-width: 0; }
.tied__band { display: flex; gap: var(--space-1); block-size: var(--band, 44px); margin-block-end: var(--space-2); }
.tied__part { flex: 1 1 0; block-size: 100%; min-inline-size: 6px; }
.tied p { margin: 0; line-height: var(--leading-body); }
.tied__sum { font-size: var(--type-3); font-weight: var(--weight-figure); }
.tied__of { font-size: var(--type-1); color: var(--text-2); }
.tied__open { font-size: var(--type-1); font-weight: var(--weight-name); }
</style>
