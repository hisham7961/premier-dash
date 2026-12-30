<script setup>
/*
 * Every study as a line, and on it the places it asks about: whole where reviewed rules are on file, hatched where nobody has reviewed
 * any, so that there is nothing to compare there yet. A place keeps its column over all of the studies, and pointing at it lights it in each.
 */
import { computed, ref } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ studies: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const near = ref(null);
const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);

/** More columns than this are narrower than their names: each study then has its places one after another. */
const MOST = 6;
const columns = computed(() => [...new Set(props.studies.flatMap(({ places }) => places.map(({ id }) => id)))].sort((a, b) => a - b));
const isEven = computed(() => columns.value.length <= MOST);
const lines = computed(() => props.studies.map((study) => {
    const without = study.places.filter(({ is_covered: covered }) => !covered).length;

    return {
        study,
        about: study.is_about_a_prospect ? t('legal.expansion.notFormed') : words(study, 'legal_entity'),
        lacks: without === 0 ? null : (without === study.places.length ? t('legal.expansion.noneCovered') : tn('legal.expansion.placesWithout', without)),
        written: inOneLine([formatDate(study.recorded_at, locale.value), study.author, study.version > 1 && t('legal.expansion.version', { n: study.version })], locale.value),
    };
}));
</script>

<template>
  <ul class="studies" :class="{ 'studies--even': isEven }" :style="{ '--columns': columns.length }">
    <li v-for="{ study, about, lacks, written } in lines" :key="study.id" class="study">
      <div class="study__told">
        <router-link :to="{ name: 'legal.expansionStudy', params: { study: study.id } }" class="study__title">{{ nameIn(words(study, 'title')) }}</router-link>
        <p><bdi>{{ about }}</bdi></p>
      </div>
      <ul class="study__places" :aria-label="t('legal.expansion.places')">
        <li
          v-for="place in study.places" :key="place.id" class="place" :class="{ 'place--without': !place.is_covered, 'is-near': near === place.id }"
          :style="isEven ? { '--column': columns.indexOf(place.id) + 1 } : null" @pointerenter="near = place.id" @pointerleave="near = null"
        >
          <Stretch v-if="!place.is_covered" look="unknown" class="place__bar" />
          <bdi class="place__name">{{ words(place, 'name') }}</bdi>
          <span class="sr-only">{{ t(place.is_covered ? 'legal.expansion.onFile' : 'legal.expansion.wants') }}</span>
        </li>
      </ul>
      <p v-if="lacks" class="study__lacks">{{ lacks }}</p>
      <p class="study__written"><bdi>{{ isolateFigures(written) }}</bdi></p>
    </li>
  </ul>
</template>

<style scoped>
.studies, .study__places { margin: 0; padding: 0; list-style: none; }
.studies { flex: 1; display: grid; align-content: start; container-type: inline-size; }
.study { display: grid; align-content: center; gap: var(--space-1) var(--space-5); padding-block: var(--space-4); }
.study + .study { border-block-start: 1px solid var(--border); }
.study:last-child { padding-block-end: 0; }
.study p { margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.study__title { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; }
.study__title:hover { text-decoration: underline; text-underline-offset: 4px; }
.study__places { display: flex; flex-wrap: wrap; gap: var(--space-1); margin-block: var(--space-2); }
.place { position: relative; display: grid; flex: 1 1 7rem; place-items: center; min-height: calc(var(--space-7) + var(--space-5)); padding-inline: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); text-align: center; color: var(--sky-on); background: var(--sky-hue); border-radius: var(--corner-small); }
.place__bar { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; }
.place__name { position: relative; padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); }
.place--without { color: var(--text-2); background: none; }
.place--without .place__name { background: var(--surface); }
.place.is-near { outline: 2px solid var(--text); outline-offset: 1px; border-radius: var(--corner-inner); }
.study p.study__lacks { color: var(--text); }
@media (min-width: 900px) { .studies { grid-auto-rows: 1fr; align-content: stretch; } }
@container (min-width: 44rem) {
    .study { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); align-items: center; }
    .study__told { grid-row: 1; }
    .study__places { grid-column: 2; grid-row: 1; margin: 0; }
    .studies--even .study__places { display: grid; grid-template-columns: repeat(var(--columns), minmax(0, 1fr)); }
    .studies--even .place { grid-column: var(--column); grid-row: 1; }
    .study__written { grid-column: 1; grid-row: 2; }
    .study__lacks { grid-column: 2; grid-row: 2; }
}
</style>
