<script setup>
/*
 * Markets by how they stand to each other, and why: one is open beneath the list with the parts of its
 * score, what would have to turn out true, and what the compliance center holds. A market whose score
 * cannot be worked out stays in the list with the reason and has no place in the order.
 */
import { computed, nextTick, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import LawCard from '../LawCard.vue';
import OpenableName from '../../OpenableName.vue';
import SaidLines from '../SaidLines.vue';
import ScoreCard from '../ScoreCard.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { formatList } from '../../../lib/format.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { pointsOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ market, score, sure, assumed_parts, law, has_to_hold }]`, those with a place first. */
    markets: { type: Array, required: true },
    day: { type: String, default: null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.ranking.${key}`, values);
const LAW = { clear: 'positive', blocked: 'danger', partly_known: 'warning' };

const chosen = ref(null);
const beneath = ref(null);
/** The reasons stand beneath a list that may be longer than the window, so they are brought to whoever asks for them. */
async function show(id) {
    chosen.value = id;
    await nextTick();
    beneath.value?.scrollIntoView?.({ block: 'nearest' });
}
const open = computed(() => props.markets.find(({ market }) => market.id === chosen.value) ?? props.markets[0] ?? null);
const nameOf = (market) => inLocale(market, 'name', locale.value);
/** What is sure to be there without the missing parts, and what there could be with them. */
const spanOf = ({ sure }) => (sure && sure.least !== sure.most ? word('span', { least: pointsOf(sure.least, locale.value), most: pointsOf(sure.most, locale.value) }) : null);
const columns = computed(() => [
    { key: 'name', label: word('market'), primary: true, prose: true },
    { key: 'score', label: word('score'), numeric: true }, { key: 'known', label: word('known'), numeric: true }, { key: 'law', label: word('law') }, { key: 'why', label: word('why'), nowrap: true },
]);
const rows = computed(() => props.markets.map((one) => ({ id: one.market.id, one, name: nameOf(one.market), relation: labelOf(one.market.relation, locale.value), score: pointsOf(one.score.value, locale.value), span: spanOf(one), known: shareOf(one.score.coverage, locale.value) })));
const partName = (key) => t(`strategy.markets.ranking.parts.${key}`);
</script>

<template>
  <div class="ranking">
    <DataTable :columns="columns" :rows="rows">
      <template #cell-name="{ row }"><span class="name"><OpenableName :to="`/strategy/markets/${row.id}`"><bdi>{{ row.name }}</bdi></OpenableName><small>{{ row.relation }}</small></span></template>
      <template #cell-score="{ row }"><span v-if="row.score" class="points"><bdi class="score">{{ isolateFigures(t('strategy.parts.score.of', { value: row.score })) }}</bdi><small v-if="row.span">{{ isolateFigures(row.span) }}</small></span><span v-else class="none">{{ word('noScore') }}</span></template>
      <template #cell-known="{ row }"><span class="num">{{ row.known }}</span></template>
      <template #cell-law="{ row }"><StatusChip :tone="LAW[row.one.law.state] ?? 'neutral'" :label="t(`strategy.parts.law.states.${row.one.law.state}`)" /></template>
      <template #cell-why="{ row }"><UiButton size="sm" variant="ghost" :aria-pressed="open?.market.id === row.id" :aria-label="`${word(open?.market.id === row.id ? 'isOpen' : 'show')}: ${row.name}`" @click.stop="show(row.id)">{{ word(open?.market.id === row.id ? 'isOpen' : 'show') }}</UiButton></template>
    </DataTable>
    <section v-if="open" ref="beneath" class="why" :aria-label="word('whyOf', { market: nameOf(open.market) })">
      <ScoreCard :key="open.market.id" :title="nameOf(open.market)" :score="open.score" :name-of="partName" :as-of="day" />
      <div class="why__beside">
        <p v-if="open.assumed_parts.length > 0" class="assumed">{{ word('assumed', { parts: formatList(open.assumed_parts.map(partName), locale) }) }}</p>
        <SaidLines :said="open.has_to_hold" :title="open.has_to_hold.length > 0 ? t('strategy.markets.market.hasToHold') : null" />
        <LawCard :standing="open.law" />
      </div>
    </section>
  </div>
</template>

<style scoped>
.ranking { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.name { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-weight: 500; overflow-wrap: anywhere; }
.name small { font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
.score { font-weight: 500; }
.points { display: grid; gap: var(--space-1); white-space: normal; }
.points small { font-size: var(--type-1); color: var(--text-3); }
.assumed { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--watch); }
.none { color: var(--text-3); }
.why { scroll-margin-block: 80px; display: grid; grid-template-columns: minmax(0, 1fr); align-items: start; gap: var(--space-4); padding: var(--space-4); border: 1px solid var(--line); border-radius: var(--corner-inner); }
.why__beside { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-4); }
@media (min-width: 960px) { .why { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); } }
</style>
