<script setup>
/* Approved rules that answer one question differently. Both are shown, and neither is chosen. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OptionalSection from '../OptionalSection.vue';
import { legalChanges as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { daysCovered, rateText } from '../../../lib/legalSources.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The place the center is narrowed to, as the parameters of a request. */
    within: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const found = useCompanyResource((signal) => api.disagreeing(props.within, signal), () => JSON.stringify(props.within));
const rows = computed(() => found.data.value?.data ?? []);

const placeOf = (row) => inLocale(row.jurisdiction, 'name', locale.value);

/** Its version, the days it covers, and its rate where it has one. */
const aboutIt = ({ version_label: label, effective_from: from, effective_to: to, outcome }) => inOneLine([
    asWritten(label),
    daysCovered(from, to, { t, locale: locale.value }),
    outcome?.rate && rateText(outcome.rate, locale.value),
], locale.value);
</script>

<template>
  <OptionalSection :title="t('legal.source.disagree')" :subtitle="t('legal.source.disagreeIntro')" :resource="found" :count="rows.length">
    <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="5">
      <ul class="pairs">
        <li v-for="row in shown" :key="row.versions.map(({ version_id: id }) => id).join('-')">
          <p>{{ inOneLine([placeOf(row), said(row.why, locale)], locale) }}</p>
          <ul class="pair">
            <li v-for="version in row.versions" :key="version.version_id">
              <span class="pair__name"><bdi>{{ inLocale(version.rule, 'title', locale) }}</bdi></span>
              <span class="pair__about">{{ isolateFigures(aboutIt(version)) }}</span>
            </li>
          </ul>
        </li>
      </ul>
    </FirstFew>
  </OptionalSection>
</template>

<style scoped>
.pairs, .pair { margin: 0; padding: 0; list-style: none; }
.pairs { background: var(--surface); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.pairs > li { padding: var(--space-4) var(--space-4); }
.pairs > li + li { border-block-start: 1px solid var(--border); }
.pairs p { margin: 0 0 var(--space-2); }
.pair { display: grid; gap: var(--space-2) var(--space-5); grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); }
.pair li { min-width: 0; padding-inline-start: var(--space-3); border-inline-start: 2px solid var(--border-strong); overflow-wrap: anywhere; }
.pair__name { display: block; font-weight: 500; }
.pair__about { display: block; font-size: var(--type-1); color: var(--text-muted); }
</style>
