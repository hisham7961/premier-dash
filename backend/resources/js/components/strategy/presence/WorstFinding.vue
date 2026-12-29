<script setup>
/* What to mend first on our sites: the open findings in the order the server gives them, the most severe first. */
import { computed } from 'vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import Tile from '../../layout/Tile.vue';
import { dayOf, labelOf } from '../../../lib/strategy/presence.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    /** The number of one site, or null for all of them. */
    site: { type: Number, default: null },
    grips: { type: Object, default: null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.${key}`, values);
const found = useStrategyResource((ask) => ask('/presence/findings', props.site === null ? {} : { place: props.site }), { also: () => props.site });
const items = computed(() => (found.data.value?.data ?? []).slice(0, 1).map((one) => ({
    key: one.id, kind: word(`severities.${one.severity}`), to: one.link, said: sentenceOf(one.said, locale.value),
    line: [inOneLine([labelOf(one.nature, locale.value), props.site === null ? one.place.host : null], locale.value), word('since', { day: dayOf(one.first_seen_on, locale.value) }), one.asks_the_law ? word('asksLaw') : null].filter(Boolean).join('. '),
})));
</script>

<template>
  <NeedsYou v-if="found.data.value" :title="word('home.mendFirst')" :items="items" :nothing="word('findings.none')" :grips="grips">
    <template #first="{ item }"><OpenableLink class="said" :to="item.to">{{ isolateFigures(item.said) }}</OpenableLink><p class="line">{{ isolateFigures(item.line) }}</p></template>
  </NeedsYou>
  <Tile v-else :title="word('home.mendFirst')" :wide="12"><ResourceState :resource="found" :rows="2" /></Tile>
</template>

<style scoped>
.said { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; text-decoration: none; overflow-wrap: anywhere; }
.said:hover { text-decoration: underline; }
.line { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
