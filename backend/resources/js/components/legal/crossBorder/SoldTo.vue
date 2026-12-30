<script setup>
/*
 * The same sales by whom they went to: businesses, individuals, and those of whom Odoo does not say which. Each stands with its total and
 * the countries in it; the last is hatched, since it belongs to one of the other two.
 */
import { computed } from 'vue';
import AmountBar from './AmountBar.vue';
import FigureText from '../../ui/FigureText.vue';
import { CUSTOMERS, longestOf } from '../../../lib/dealings.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The countries sold to, each with a cell for every kind of customer or null. */
    countries: { type: Array, required: true },
    /** The same cells for all countries together. */
    everywhere: { type: Object, required: true },
    behind: { type: Function, required: true },
    counted: { type: Function, required: true },
});
const { t, locale } = useI18n();

const kinds = computed(() => CUSTOMERS.map((who) => ({ who, all: props.everywhere[who], rows: props.countries.filter((row) => row[who]) })));
const most = computed(() => longestOf(CUSTOMERS.map((who) => props.everywhere[who]?.amount)));
const nameOf = (row) => (row.country ? saidIn(row.country, locale.value) : t('legal.crossBorder.dealing.noCountry'));
</script>

<template>
  <ul class="kinds">
    <li v-for="{ who, all, rows } in kinds" :key="who">
      <h4>{{ t(`legal.crossBorder.dealing.customers.${who}`) }}</h4>
      <template v-if="all">
        <p class="kinds__all"><FigureText :metric="all.amount" /></p>
        <AmountBar :metric="all.amount" :most="most" :look="who === 'not_known' ? 'open' : 'full'" :hue="who === 'not_known' ? 'amber' : 'sky'" />
        <p v-if="countries.length > 1"><router-link :to="behind('sales', { isEverywhere: true }, who)">{{ t('legal.crossBorder.dealing.everywhere') }}: {{ counted('sales', all) }}</router-link></p>
        <ul>
          <li v-for="row in rows" :key="row.id"><bdi>{{ nameOf(row) }}</bdi><FigureText :metric="row[who].amount" /><router-link :to="behind('sales', row, who)">{{ counted('sales', row[who]) }}</router-link></li>
        </ul>
      </template>
      <p v-else>{{ t('legal.crossBorder.dealing.none') }}</p>
    </li>
  </ul>
</template>

<style scoped>
.kinds { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: var(--space-5) var(--space-6); font-size: var(--type-1); line-height: var(--leading-body); }
ul { margin: 0; padding: 0; list-style: none; }
h4, p { margin: 0; }
h4 { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.kinds > li { display: grid; align-content: start; gap: var(--space-2); min-inline-size: 0; }
.kinds__all { font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.kinds ul li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-3); padding-block: var(--space-2); border-block-start: 1px solid var(--line); }
.kinds ul a { grid-column: 1 / -1; }
.kinds ul bdi { font-weight: var(--weight-name); }
a { color: var(--text-2); text-underline-offset: 4px; }
</style>
