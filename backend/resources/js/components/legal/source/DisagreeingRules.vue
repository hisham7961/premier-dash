<script setup>
/*
 * Approved rules that answer one question differently, face to face. Both are shown at one size, and neither is chosen. A rate is the answer
 * itself and stands large; why they clash is said once where it is the same for all of them.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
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

const whys = computed(() => new Set(rows.value.map(({ why }) => said(why, locale.value))));
/** Its version and the days it covers. */
const aboutIt = ({ version_label: label, effective_from: from, effective_to: to }) => inOneLine([
    asWritten(label),
    daysCovered(from, to, { t, locale: locale.value }),
], locale.value);
</script>

<template>
  <OptionalSection :title="t('legal.source.disagree')" :subtitle="t('legal.source.disagreeIntro')" :resource="found" :count="rows.length">
    <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="4">
      <p v-if="whys.size === 1 && rows.length > 1" class="why">{{ [...whys][0] }}</p>
      <ul class="pairs">
        <li v-for="row in shown" :key="row.versions.map(({ version_id: id }) => id).join('-')">
          <p>{{ whys.size === 1 && rows.length > 1 ? placeOf(row) : inOneLine([placeOf(row), said(row.why, locale)], locale) }}</p>
          <ul class="pair">
            <li v-for="version in row.versions" :key="version.version_id">
              <b v-if="version.outcome?.rate" class="pair__rate big">{{ isolateFigures(rateText(version.outcome.rate, locale)) }}</b>{{ ' ' }}
              <OpenableName class="pair__name" :to="{ name: 'legal.rule', params: { version: version.version_id } }"><bdi>{{ inLocale(version.rule, 'title', locale) }}</bdi></OpenableName>{{ ' ' }}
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
.pairs { display: grid; gap: var(--space-2); grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); font-size: var(--type-1); line-height: var(--leading-body); }
.pairs p { margin: 0 0 var(--space-2); color: var(--text-2); }
.why { margin: 0 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.pairs > li { padding: var(--space-4); background: var(--surface); border-radius: var(--corner-inner); }
.pair { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); block-size: calc(100% - 30px); gap: var(--space-1); }
.pair > li { display: grid; align-content: end; gap: var(--space-1); min-inline-size: 0; padding: var(--space-3) var(--space-4); background: var(--up); border-radius: var(--corner-small) var(--corner-mark) var(--corner-mark) var(--corner-small); overflow-wrap: anywhere; }
.pair > li + li { border-radius: var(--corner-mark); }
.pair > li:last-child { border-start-end-radius: var(--corner-small); border-end-end-radius: var(--corner-small); border-start-start-radius: var(--corner-mark); border-end-start-radius: var(--corner-mark); }
.pair__rate { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.pair__name { font-weight: var(--weight-name); color: var(--text); }
.pair__about { color: var(--text-2); }
@media (max-width: 640px) { .pair { grid-auto-flow: row; block-size: auto; } }
</style>
