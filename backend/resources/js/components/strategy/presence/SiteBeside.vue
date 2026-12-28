<script setup>
/* One site of ours beside those of confirmed competitors, by the same measures. What was not read of somebody is not known, and never nought. */
import { computed } from 'vue';
import CompareTable from '../CompareTable.vue';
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

function factOf(one, key) {
    if (!one || one.value === null) return null;
    const written = key === 'middle_ms' ? waitOf(one.value, t, locale.value) : percentOf(one.value, locale.value);

    return { said: one.some !== null && one.of !== null ? `${written} (${word('measure', { some: count(one.some), of: count(one.of) })})` : written };
}
const nameOf = (peer) => inLocale(peer, 'name', locale.value) ?? peer.address;
const things = computed(() => [{ key: 'ours', name: word('ours') }, ...props.beside.peers.map((one) => ({ key: `p${one.place_id}`, name: nameOf(one) }))]);
const lines = computed(() => props.beside.measures.map((one) => ({
    key: one.key, label: sentenceOf(one.title, locale.value), note: one.stands ? word(`stands.${one.stands}`) : null,
    facts: Object.fromEntries([['ours', factOf(one.ours, one.key)], ...one.peers.map((theirs) => [`p${theirs.place_id}`, factOf(theirs, one.key)])]),
})));
</script>

<template>
  <div>
    <SaidLines :said="beside.said" />
    <template v-if="beside.peers.length > 0">
      <CompareTable :things="things" :lines="lines" :caption="word('beside')" />
      <h3>{{ word('readOf') }}</h3>
      <ul class="read">
        <li v-for="one in beside.peers" :key="one.place_id">
          <WebLink :address="one.address" />
          <span>{{ one.read_at ? t('strategy.parts.fresh.asOf', { day: dayOf(one.read_at, locale) }) : sentenceOf(one.why, locale) ?? t('strategy.presence.looks.never') }}</span>
        </li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
h3 { margin: var(--space-4) 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.read { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.read li { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
