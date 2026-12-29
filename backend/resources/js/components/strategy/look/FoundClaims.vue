<script setup>
/*
 * What its pages say, matter by matter: the value large, and under it in one quiet line the source and its day. Two values that disagree stand
 * first and beside each other with their sources, the nearest source first, and none of them is chosen. Copies of one text were counted once by
 * the server. How sure most of them are is said once under them.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import ListNotes from '../../legal/ListNotes.vue';
import StatusChip from '../../StatusChip.vue';
import { CLAIM_TONES, readValue, saysSomething, webAddress } from '../../../lib/strategy/look.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useUsualState } from '../../../composables/useUsualState.js';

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
})).sort((one, other) => other.values.length - one.values.length));
const { isSaid, usual } = useUsualState(() => rows.value);
</script>

<template>
  <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="8">
    <ul class="claims">
      <li v-for="claim in shown" :key="claim.key" :class="{ 'is-split': claim.values.length > 1 }">
        <p class="claims__what">{{ claim.what }}<template v-if="claim.about">: <bdi>{{ claim.about }}</bdi></template><StatusChip v-if="isSaid(claim)" class="claims__state" :tone="claim.tone" :label="claim.state" /></p>
        <div class="claims__values">
          <div v-for="value in claim.values" :key="value.key">
            <p class="claims__says"><bdi>{{ value.text }}</bdi><small v-if="value.place">{{ value.place }}</small></p>
            <p v-for="source in value.sources" :key="source.key" class="claims__source">
              <a v-if="source.address" :href="source.address" target="_blank" rel="noopener noreferrer" :aria-label="t('strategy.parts.evidence.goOf', { what: source.host })"><bdi>{{ source.host }}</bdi></a>
              <bdi v-else>{{ source.host }}</bdi>
              <span>{{ isolateFigures(source.when) }}</span>
            </p>
          </div>
        </div>
        <p v-if="claim.copies" class="claims__source">{{ isolateFigures(claim.copies) }}</p>
      </li>
    </ul>
    <ListNotes v-if="usual.length > 0" :notes="usual" />
  </FirstFew>
</template>

<style scoped>
.claims { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 19rem), 1fr)); gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.claims .is-split { grid-column: 1 / -1; padding: var(--space-4) var(--space-5); border-radius: var(--corner-inner); background: var(--up); }
.claims p { margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.claims__what { font-size: var(--type-1); color: var(--text-2); }
.claims__state { margin-inline-start: var(--space-2); }
.claims__values { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: var(--space-3) var(--space-5); }
.claims__says { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.is-split .claims__says { font-size: var(--type-4); }
.claims__says small, .claims__source { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.claims__source { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.claims__source a { color: var(--text-2); text-decoration-line: underline; }
</style>
