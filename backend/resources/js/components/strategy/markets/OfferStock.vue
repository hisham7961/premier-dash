<script setup>
/*
 * What the warehouse holds of one offer, how long it lasts at home, and how much of it could be sold elsewhere:
 * a range on the length of what is on hand, with everything it supposes beneath it. What nobody knows is said with its reason and is never nought.
 */
import { computed } from 'vue';
import FigureStrip from '../../FigureStrip.vue';
import ResourceState from '../../ResourceState.vue';
import SaidLines from '../SaidLines.vue';
import Stretch from '../../marks/Stretch.vue';
import { dayOn, formatDate, formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { known } from '../../charts/scale.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ market: { type: [Number, String], required: true }, offer: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.stock.${key}`, values);
const stock = useStrategyResource((ask) => ask(`/markets/${props.market}/stock`, { 'offers[]': props.offer.key }), { also: () => [props.market, props.offer.key] });

const answer = computed(() => stock.data.value?.data[0] ?? null);
const number = (count) => formatNumber(count, { locale: locale.value });
const day = (on, key) => (on ? word(key, { day: formatDate(on, locale.value) }) : null);
const figures = (one, read) => [
    { key: 'elsewhere', label: word('elsewhere'), metric: one.elsewhere, kind: 'quantity' },
    { key: 'lasts', label: word('lasts'), metric: one.lasts_days, kind: 'count', note: day(one.runs_out_on, 'runsOut') },
    { key: 'on_hand', label: word('onHand'), metric: one.on_hand, kind: 'quantity' },
    { key: 'promised', label: word('promised'), metric: one.promised, kind: 'quantity' },
    { key: 'on_the_way', label: word('onTheWay'), metric: one.on_the_way, kind: 'quantity', note: day(one.next_arrives_on, one.next_arrives_on < read ? 'wasDue' : 'arrives') },
];
/** How much of what is on hand could go elsewhere, and what is promised of it already. Nothing is drawn of what is not known, nor where more is told than lies there. */
const drawnOf = ({ on_hand: hand, elsewhere, promised }) => {
    const [all, low, high, kept] = [hand?.value, elsewhere?.value ?? elsewhere?.low, elsewhere?.value ?? elsewhere?.high, promised?.value].map(known);
    if (!(all > 0) || low === null || high === null || low < 0 || high < low || high + (kept ?? 0) > all) return null;
    const share = (value) => `${(value / all) * 100}%`;

    return [{ key: 'elsewhere', look: 'full', hue: 'sky', wide: share(low) }, { key: 'open', look: 'open', hue: 'sky', wide: share(high - low) }, { key: 'promised', look: 'full', hue: 'graphite', wide: share(kept ?? 0) }].filter(({ wide }) => wide !== '0%');
};
/** The day the books were last read. What was due before it and has still not come was expected, and is not coming next. */
const dayRead = (book) => book.sources.filter((source) => source.read_at).map((source) => dayOn(source.read_at)).sort().at(-1) ?? '';
/** Those that are old since one time are told in one line. */
const readings = (book) => {
    const told = new Map();
    for (const source of book.sources.filter((its) => its.read_at)) {
        const at = formatDateTime(source.read_at, locale.value);
        const key = source.is_old ? at : source.source;
        told.set(key, { key, at, isOld: source.is_old, names: [...(told.get(key)?.names ?? []), inLocale(source.name, 'text', locale.value)] });
    }

    return [...told.values()];
};
</script>

<template>
  <div class="stock" role="status">
    <h4>{{ word('title') }}</h4>
    <ResourceState :resource="stock" :rows="2">
      <template v-if="answer">
        <p v-if="answer.why" class="stock__why">{{ isolateFigures(inLocale(answer.why, 'detail', locale)) }}</p>
        <p v-else-if="answer.looked_at < answer.in_all" class="stock__why">{{ word('lookedAt', { looked: number(answer.looked_at), all: number(answer.in_all) }) }}</p>
        <section v-for="book in answer.books" :key="book.company_id" class="stock__book">
          <div v-for="one in book.products" :key="one.product_id" class="stock__one">
            <h5><bdi>{{ one.name }}</bdi><span v-if="one.unit" class="stock__unit"><bdi>{{ one.unit }}</bdi></span></h5>
            <p v-if="answer.books.length > 1" class="stock__why"><bdi>{{ book.name }}</bdi></p>
            <template v-if="drawnOf(one)">
              <span class="stock__bar" aria-hidden="true"><Stretch v-for="piece in drawnOf(one)" :key="piece.key" :class="`is-${piece.key}`" :look="piece.look" :hue="piece.hue" :round="8" :style="{ inlineSize: piece.wide }" /></span>
              <p class="stock__key" aria-hidden="true"><span v-for="piece in drawnOf(one).filter(({ key }) => key !== 'open')" :key="piece.key"><Stretch look="full" :hue="piece.hue" :round="4" />{{ word(piece.key) }}</span></p>
            </template>
            <FigureStrip :figures="figures(one, dayRead(book))" />
            <SaidLines :said="one.supposes" :title="one.supposes.length > 0 ? word('supposes') : null" />
          </div>
          <ul class="stock__reads">
            <li v-for="one in readings(book)" :key="one.key" :class="{ 'is-old': one.isOld }">
              {{ word(one.isOld ? 'lastReadAt' : 'readAt', { source: formatList(one.names, locale), at: one.at }) }}
            </li>
          </ul>
        </section>
      </template>
    </ResourceState>
  </div>
</template>

<style scoped>
.stock { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding: var(--space-5); background: var(--up); border-radius: var(--corner-inner); }
.stock h4, .stock h5 { margin: 0; font-size: var(--type-1); font-weight: 500; }
.stock h4 { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.stock__book, .stock__one { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.stock__bar { display: flex; gap: var(--space-1); block-size: 28px; border-radius: var(--corner-small); background: var(--tile); }
.stock__bar .stretch { flex: none; block-size: 100%; }
.stock__bar .is-promised { margin-inline-start: auto; }
.stock__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.stock__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.stock__key .stretch { inline-size: 12px; block-size: 12px; }
/* The figures stand on the ground of the piece and bring none of their own. */
.stock__one :deep(.strip) { margin-inline: calc(-1 * var(--space-4)); background: none; border-radius: 0; }
.stock__unit { margin-inline-start: var(--space-2); font-weight: 400; color: var(--text-3); }
.stock__why { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.stock__reads { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.stock__reads .is-old { font-weight: 500; color: var(--text); }
</style>
