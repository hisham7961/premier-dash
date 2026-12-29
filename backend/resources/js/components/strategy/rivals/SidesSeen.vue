<script setup>
/* What was seen of each side of one of them: a mark for each thing seen, up to a dozen, and its count. The sides nothing was seen of stand together in one line under it. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { labelOf } from '../../../lib/strategy/rivals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rival: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.rivals.overview.${key}`, values);
const MOST = 12;
/** Products and prices are counted by their items: a price is no saying beside them. */
const seen = computed(() => props.rival.dimensions.filter(({ count }) => count > 0).map((one) => ({
    key: one.value, label: labelOf(one, locale.value), marks: Math.min(MOST, one.count), n: formatNumber(one.count, { locale: locale.value }), isByItem: ['product', 'price'].includes(one.value),
    last: one.last_seen_on ? formatDate(one.last_seen_on, locale.value) : null, to: `/strategy/competitors/${props.rival.id}?tab=${['product', 'price'].includes(one.value) ? 'items' : `evidence&dimension=${one.value}`}`,
})));
const unseen = computed(() => {
    const groups = new Map();
    for (const one of props.rival.dimensions.filter(({ count }) => count === 0)) { const why = sentenceOf(one.why_none, locale.value) ?? ''; groups.set(why, [...(groups.get(why) ?? []), labelOf(one, locale.value)]); }

    return [...groups].map(([why, names]) => ({ why, names: formatList(names, locale.value) }));
});
</script>

<template>
  <Tile :title="word('sides')" :wide="12">
    <ul v-if="seen.length > 0" class="sides">
      <li v-for="one in seen" :key="one.key"><OpenableLink :to="one.to">{{ one.label }}</OpenableLink><span class="sides__marks" aria-hidden="true"><i v-for="n in one.marks" :key="n" /></span><b class="num" :aria-label="word(one.isByItem ? 'items' : 'seen', { n: one.n })">{{ one.n }}</b><small>{{ one.last }}</small></li>
    </ul>
    <p v-for="one in unseen" :key="one.why" class="sides__none"><b>{{ one.names }}</b> {{ one.why }}</p>
    <template v-if="unseen.length > 0" #foot><p class="sides__none">{{ word('sidesNote') }}</p></template>
  </Tile>
</template>

<style scoped>
.sides { display: grid; gap: var(--space-2); margin: 0 0 var(--space-3); padding: 0; list-style: none; font-size: var(--type-1); }
.sides li { display: grid; grid-template-columns: minmax(0, 1fr) auto 1.6rem 6.4rem; align-items: center; gap: var(--space-2); min-block-size: 24px; }
.sides a { color: var(--text); font-weight: var(--weight-word); text-decoration: none; }
.sides a:hover { text-decoration: underline; }
.sides__marks { display: flex; gap: var(--space-1); }
.sides__marks i { inline-size: 10px; block-size: 10px; border-radius: 50%; background: var(--teal-hue); }
.sides b { font-weight: var(--weight-figure); text-align: end; }
.sides small { color: var(--text-3); font-size: var(--type-1); text-align: end; }
.sides__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.sides__none b { font-weight: var(--weight-word); color: var(--text-2); }
.sides__none + .sides__none { margin-block-start: var(--space-1); }
</style>
