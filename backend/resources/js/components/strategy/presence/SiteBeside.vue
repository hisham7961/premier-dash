<script setup>
/* One site of ours beside those of confirmed competitors, by the same measures. What was not read of somebody is not known, and never nought. */
import { computed } from 'vue';
import BesideLanes from '../BesideLanes.vue';
import SaidLines from '../SaidLines.vue';
import WebLink from './WebLink.vue';
import { dayOf, percentOf, waitOf } from '../../../lib/strategy/presence.js';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

/** `beside_peers` of a site. */
const props = defineProps({ beside: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.site.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });

function valueOf(one, key) {
    if (!one || one.value === null) return null;
    const written = key === 'middle_ms' ? waitOf(one.value, t, locale.value) : percentOf(one.value, locale.value);

    return { at: one.value, words: one.some !== null && one.of !== null ? `${written} (${word('measure', { some: count(one.some), of: count(one.of) })})` : written };
}
const nameOf = (peer) => inLocale(peer, 'name', locale.value) ?? peer.address;
const parties = computed(() => [{ key: 'ours', name: word('ours'), isOurs: true }, ...props.beside.peers.map((one) => ({ key: `p${one.place_id}`, name: nameOf(one) }))]);
const measures = computed(() => props.beside.measures.map((one) => ({
    key: one.key, label: sentenceOf(one.title, locale.value), note: one.stands ? word(`stands.${one.stands}`) : null, most: one.key === 'middle_ms' ? 0 : 100,
    values: Object.fromEntries([['ours', valueOf(one.ours, one.key)], ...one.peers.map((theirs) => [`p${theirs.place_id}`, valueOf(theirs, one.key)])]),
})));
</script>

<template>
  <div>
    <SaidLines :said="beside.said" />
    <template v-if="beside.peers.length > 0">
      <BesideLanes class="lanes" :parties="parties" :measures="measures" />
      <p class="read">{{ word('readOf') }}: <span v-for="one in beside.peers" :key="one.place_id"><WebLink :address="one.address" /> {{ one.read_at ? t('strategy.parts.fresh.asOf', { day: dayOf(one.read_at, locale) }) : sentenceOf(one.why, locale) ?? t('strategy.presence.looks.never') }}</span></p>
    </template>
  </div>
</template>

<style scoped>
.lanes { margin-block: var(--space-4); }
.read { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
