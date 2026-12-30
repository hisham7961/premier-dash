<script setup>
/*
 * Markets held against each other by the parts that count: a row each, a column for each part that is known of one of them at least, and in
 * it how the market stands there of a hundred. A part not known of a market is hatched. The row that is pressed is read beside it. Parts and
 * markets nothing is known of take no room in the grid and are named under it.
 *
 *     <MarketWeave :markets="[{ market, score, sure, law }]" :chosen="4" @choose="…" />
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { asWritten, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { known } from '../../charts/scale.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { pointsOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ markets: { type: Array, required: true }, chosen: { type: Number, default: null } });
const emit = defineEmits(['choose']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.ranking.${key}`, values);
const nameOf = (one) => inLocale(one.market, 'name', locale.value);
const partOf = (one, key) => known(one.score.parts.find((part) => part.key === key)?.value);
const isTold = (one) => one.score.value !== null || one.score.parts.some(({ value }) => known(value) !== null);
const keys = computed(() => [...new Set(props.markets.flatMap(({ score }) => score.parts.map(({ key }) => key)))]);
const columns = computed(() => keys.value.filter((key) => props.markets.some((one) => partOf(one, key) !== null)));
const unknown = computed(() => keys.value.filter((key) => !columns.value.includes(key)));
const told = computed(() => props.markets.filter(isTold));
/** Where one has a score the last column holds scores, and one without says so in words. */
const ranks = computed(() => told.value.some(({ score }) => score.value !== null));
const others = computed(() => props.markets.filter((one) => !isTold(one)));
const lawOf = (one) => (['clear', 'blocked', 'partly_known'].includes(one.law.state) ? `${word('law')}: ${t(`strategy.parts.law.states.${one.law.state}`)}` : null);
const about = (one) => formatFacts([labelOf(one.market.relation, locale.value), lawOf(one)], locale.value);
const standing = (one, key) => `${word(`parts.${key}`)}: ${partOf(one, key) === null ? t('strategy.parts.score.notKnown') : pointsOf(partOf(one, key), locale.value)}`;
const pressed = (one) => `${word(props.chosen === one.market.id ? 'isOpen' : 'show')}: ${nameOf(one)}`;
const endOf = (one) => (one.score.value !== null ? pointsOf(one.score.value, locale.value) : ranks.value ? word('noScore') : shareOf(one.score.coverage, locale.value));
/** A row is heard with all that is written on it. */
const heard = (one) => inOneLine([pressed(one), about(one), endOf(one)].filter(Boolean), locale.value);
</script>

<template>
  <div class="weave" :style="{ '--parts': Math.max(1, columns.length) }">
    <template v-if="told.length > 0">
      <div class="weave__head" aria-hidden="true"><span /><span v-for="key in columns" :key="key" class="weave__part">{{ word(`short.${key}`) }}</span><span class="weave__end">{{ word(ranks ? 'scoreOrKnown' : 'known') }}</span></div>
      <ul>
        <li v-for="one in told" :key="one.market.id">
          <button type="button" class="weave__row" :class="{ 'is-chosen': chosen === one.market.id }" :aria-pressed="chosen === one.market.id" :aria-label="heard(one)" @click="emit('choose', one.market.id)">
            <span class="weave__name"><bdi>{{ nameOf(one) }}</bdi><small>{{ about(one) }}</small></span>
            <span v-for="key in columns" :key="key" class="weave__cell"><Stretch :look="partOf(one, key) === null ? 'unknown' : 'rest'" :round="9" /><Stretch v-if="partOf(one, key) !== null" class="weave__fill" :style="{ inlineSize: `${Math.max(12, Math.min(100, partOf(one, key)))}%` }" hue="teal" :round="9" /></span>
            <span class="weave__end num" :class="{ 'is-score': one.score.value !== null, 'is-none': ranks && one.score.value === null }">{{ isolateFigures(endOf(one)) }}</span>
          </button>
          <span class="sr-only">{{ formatFacts(columns.map((key) => standing(one, key)), locale) }}</span>
        </li>
      </ul>
    </template>
    <div v-if="others.length > 0" class="weave__others">
      <p>{{ word('nothingKnown') }}</p>
      <ul><li v-for="one in others" :key="one.market.id"><button type="button" :class="{ 'is-chosen': chosen === one.market.id }" :aria-pressed="chosen === one.market.id" :aria-label="pressed(one)" @click="emit('choose', one.market.id)"><bdi>{{ nameOf(one) }}</bdi></button></li></ul>
    </div>
    <p v-if="told.length > 0 && unknown.length > 0" class="weave__none">{{ word('noneKnows', { parts: formatList(unknown.map((key) => asWritten(word(`parts.${key}`))), locale) }) }}</p>
  </div>
</template>

<style scoped>
.weave { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.weave ul { margin: 0; padding: 0; list-style: none; }
.weave p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.weave button { appearance: none; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.weave__head, .weave .weave__row { display: grid; grid-template-columns: minmax(0, 2.4fr) repeat(var(--parts), minmax(0, 1fr)) 4.5rem; align-items: center; gap: var(--space-2); inline-size: 100%; padding-inline: var(--space-3); }
.weave__head { font-size: var(--type-1); color: var(--text-3); }
.weave__part { text-align: center; overflow-wrap: anywhere; }
.weave__end { text-align: end; }
.weave .weave__row { min-block-size: 64px; padding-block: var(--space-2); border-radius: var(--corner-inner); }
.weave .weave__row:hover { background: color-mix(in srgb, var(--text) 6%, transparent); }
.weave .is-chosen { box-shadow: inset 0 0 0 2px var(--signal); }
.weave__name { display: grid; gap: var(--space-1); min-inline-size: 0; font-size: var(--type-3); font-weight: 600; overflow-wrap: anywhere; }
.weave__name small { font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
.weave__cell { position: relative; block-size: 30px; }
.weave__cell > * { position: absolute; inset-block: 0; inset-inline-start: 0; inline-size: 100%; block-size: 100%; }
.weave__row .weave__end { font-size: var(--type-3); font-weight: 600; color: var(--text-2); }
.weave__row .weave__end.is-score { font-size: var(--type-5); font-weight: var(--weight-figure); color: var(--text); }
.weave__row .weave__end.is-none { font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
.weave__others { display: grid; gap: var(--space-2); }
.weave__others ul { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.weave .weave__others button { min-block-size: 40px; padding: var(--space-2) var(--space-4); border-radius: var(--corner-pill); background: color-mix(in srgb, var(--text) 8%, transparent); font-size: var(--type-2); }
@media (max-width: 719px) {
  .weave__head, .weave .weave__row { grid-template-columns: repeat(var(--parts), minmax(0, 1fr)) 3rem; padding-inline: var(--space-2); }
  .weave__head > :first-child { display: none; }
  .weave__name { grid-column: 1 / -1; }
}
</style>
