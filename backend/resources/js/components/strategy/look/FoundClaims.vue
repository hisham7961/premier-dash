<script setup>
/*
 * What its pages say, matter by matter. Two values that disagree both stand there with their sources, the
 * nearest source first, and none of them is chosen. Copies of one text were counted once by the server.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { CLAIM_TONES, readValue, saysSomething, webAddress } from '../../../lib/strategy/look.js';
import { countryName } from '../../../lib/countries.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ claims: { type: Array, required: true } });

const { t, tn, locale } = useI18n();
const rows = computed(() => props.claims.filter(saysSomething).map((claim, index) => ({
    key: index, what: said(claim.what, locale.value), about: claim.about, state: said(claim.state, locale.value), tone: CLAIM_TONES[claim.state.code],
    copies: claim.copies > 0 ? tn('strategy.look.claims.copies', claim.copies) : null,
    values: claim.values.map((one, at) => ({
        key: at, text: readValue(one, locale.value, claim.what.code), place: countryName(one.place, locale.value),
        sources: one.sources.map((source) => ({
            key: source.observation_id ?? `${source.host}${source.observed_on}`, host: source.host, address: webAddress(source.address),
            when: [source.kind?.code === 'unknown' ? null : said(source.kind, locale.value), source.published_on ? t('strategy.look.claims.published', { day: formatDate(source.published_on, locale.value) }) : null, t('strategy.look.claims.seen', { day: formatDate(source.observed_on, locale.value) })].filter(Boolean).join('. '),
        })),
    })),
})));
</script>

<template>
  <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="8">
    <ul class="claims">
      <li v-for="claim in shown" :key="claim.key">
        <div class="claims__head">
          <p class="claims__what">{{ claim.what }}<template v-if="claim.about">: <bdi>{{ claim.about }}</bdi></template></p>
          <StatusChip :tone="claim.tone" :label="claim.state" />
        </div>
        <div class="claims__values" :class="{ 'claims__values--two': claim.values.length > 1 }">
          <div v-for="value in claim.values" :key="value.key" class="claims__value">
            <p class="claims__says"><bdi>{{ value.text }}</bdi><small v-if="value.place">{{ value.place }}</small></p>
            <p v-for="source in value.sources" :key="source.key" class="claims__source">
              <a v-if="source.address" :href="source.address" target="_blank" rel="noopener noreferrer" :aria-label="t('strategy.parts.evidence.goOf', { what: source.host })"><bdi>{{ source.host }}</bdi></a>
              <bdi v-else>{{ source.host }}</bdi>
              <span>{{ isolateFigures(source.when) }}</span>
            </p>
          </div>
        </div>
        <p v-if="claim.copies" class="claims__copies">{{ claim.copies }}</p>
      </li>
    </ul>
  </FirstFew>
</template>

<style scoped>
.claims { margin: 0; padding: 0; list-style: none; }
.claims > li { padding-block: 12px; border-block-end: 1px solid var(--border); }
.claims > li:last-child { border-block-end: 0; }
.claims__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 6px 12px; }
.claims p { margin: 0; line-height: 1.7; overflow-wrap: anywhere; }
.claims__what { font-size: 13.5px; color: var(--text-muted); }
.claims__values--two { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: 8px 20px; }
.claims__values--two .claims__value { padding-inline-start: 12px; border-inline-start: 2px solid var(--border-strong); }
.claims__says { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 8px; font-size: 15px; font-weight: 600; color: var(--text); font-variant-numeric: tabular-nums; }
.claims__says small, .claims__source, .claims__copies { font-size: 13px; font-weight: 400; color: var(--text-muted); }
.claims__source { display: flex; flex-wrap: wrap; gap: 0 8px; }
.claims__source a { color: var(--brand-ink); }
</style>
