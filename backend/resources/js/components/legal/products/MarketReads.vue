<script setup>
/*
 * How a market classes a product and what limits bringing it in, each with the text or the rule it was read in and the days it holds.
 *
 * Nothing is written over: what the product was before stays under what it is now, and so does a class that was recorded by mistake,
 * with what became of it in place of its days. A limit that ended stays as well.
 */
import { computed } from 'vue';
import ListNotes from '../ListNotes.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, calledBy, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { holdsFor, plainDecimal, schemesWithoutAClass } from '../../../lib/legalProducts.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** From `useFileActs()`. */
    acts: { type: Object, required: true },
});
const { t, locale } = useI18n();
const said = (key, values) => t(`legal.products.file.${key}`, values);

const counts = ({ standing }) => !['put_right', 'taken_back'].includes(standing);
function since(row) {
    if (counts(row)) return holdsFor(row, { t, locale: locale.value });
    if (row.standing === 'put_right') return said('classPutRight');

    return row.taken_back_because ? said('classTakenBecause', { why: asWritten(row.taken_back_because) }) : said('classTaken');
}
const asked = computed(() => schemesWithoutAClass(props.file).map((scheme) => said('classAsked', { scheme: asWritten(scheme) })));

const amount = (row) => (row.quota_quantity ? `${formatNumber(plainDecimal(row.quota_quantity), { locale: locale.value })} ${row.quota_unit}` : null);
const holds = (row) => `${formatDate(row.effective_from, locale.value)}. ${row.effective_to ? said('untilDay', { on: formatDate(row.effective_to, locale.value) }) : t('legal.shared.openEnded')}`;
const mayLimit = computed(() => props.acts.mayWrite && props.acts.importRules);
</script>

<template>
  <Tile v-if="file.classifications.length > 0" :title="said('classes')" :wide="file.restrictions.length > 0 ? 6 : 12">
    <template v-if="acts.mayWrite" #acts><UiButton size="sm" @click="acts.addClass()">{{ said('addClass') }}</UiButton></template>
    <ul class="reads">
      <li v-for="row in file.classifications" :key="row.id" :class="{ 'is-over': row.standing !== 'now' }">
        <p class="reads__name"><b class="reads__code"><bdi>{{ row.code ?? t('legal.shared.notRecorded') }}</bdi></b> <bdi>{{ row.scheme }}</bdi></p>
        <p>
          {{ said('readIn') }} <a v-if="row.source_url" :href="row.source_url" target="_blank" rel="noopener noreferrer"><bdi>{{ row.source }}</bdi></a><bdi v-else>{{ row.source ?? t('legal.shared.notRecorded') }}</bdi>
        </p>
        <p>{{ said('holds') }}: {{ isolateFigures(since(row)) }}</p>
        <div v-if="acts.mayWrite && counts(row)" class="reads__acts">
          <UiButton size="sm" variant="ghost" :aria-label="calledBy(t('legal.shared.correct'), row.code)" @click="acts.correctClass(row)">{{ t('legal.shared.correct') }}</UiButton>
          <UiButton v-if="!row.effective_to" size="sm" variant="ghost" :aria-label="calledBy(t('legal.shared.end'), row.code)" @click="acts.endClass(row)">{{ t('legal.shared.end') }}</UiButton>
        </div>
      </li>
    </ul>
    <template v-if="asked.length > 0" #foot><ListNotes :notes="asked" /></template>
  </Tile>

  <Tile v-if="file.restrictions.length > 0" :title="said('limits')" :wide="file.classifications.length > 0 ? 6 : 12">
    <template v-if="mayLimit" #acts><UiButton size="sm" @click="acts.addLimit()">{{ said('addLimit') }}</UiButton></template>
    <ul class="reads">
      <li v-for="row in file.restrictions" :key="row.id" :class="{ 'is-over': !row.in_force }">
        <p class="reads__name"><b class="reads__code"><bdi>{{ amount(row) ?? said(`limitKind.${row.kind}`) }}</bdi></b> <span v-if="amount(row)">{{ said(`limitKind.${row.kind}`) }}</span></p>
        <p><bdi>{{ inLocale(row, 'summary', locale) }}</bdi></p>
        <p>{{ t('legal.shared.rule') }}: <bdi>{{ inLocale(row, 'rule_title', locale) }}</bdi></p>
        <p>{{ t('legal.shared.from') }} {{ isolateFigures(holds(row)) }}</p>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.reads { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.reads li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-4); }
.reads p { grid-column: 1; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.reads .reads__name { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
.reads__code { font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); color: var(--text); }
.reads .is-over .reads__code { font-size: var(--type-2); color: var(--text-2); }
.reads a { color: var(--text); text-underline-offset: 3px; }
.reads__acts { display: flex; grid-area: 1 / 2 / span 3; align-items: start; gap: var(--space-1); }
@media (max-width: 720px) { .reads__acts { grid-area: auto / 1; margin-inline-start: calc(-1 * var(--space-3)); } }
</style>
