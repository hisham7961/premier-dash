<script setup>
/*
 * What went to each country and what came from it, a lane each: sold, received and paid beside one another, drawn against the longest of
 * them all. The entity's own country is the pale lane, since nothing on it crossed a border. A way nothing went at all is said in one
 * line. Every figure opens the documents it was added up from.
 */
import { computed } from 'vue';
import AmountBar from './AmountBar.vue';
import FigureText from '../../ui/FigureText.vue';
import { longestOf } from '../../../lib/dealings.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    countries: { type: Array, required: true },
    /** The parts of the books that are open and have figures: of `sales`, `received` and `paid`. */
    parts: { type: Array, required: true },
    /** (part, row) => the address of its records. */
    behind: { type: Function, required: true },
    /** (part, cell) => how many documents, in words. */
    counted: { type: Function, required: true },
});
const { t, locale } = useI18n();

const HUES = { sales: 'sky', received: 'teal', paid: 'orchid' };
const used = computed(() => props.parts.filter((part) => props.countries.some((row) => row[part])));
const unused = computed(() => props.parts.filter((part) => !used.value.includes(part)));
const most = computed(() => longestOf(props.countries.flatMap((row) => used.value.map((part) => row[part]?.amount))));
</script>

<template>
  <div class="lanes" :style="{ '--ways': used.length }">
    <div class="lanes__heads" aria-hidden="true"><span /><b v-for="part in used" :key="part">{{ t(`legal.crossBorder.dealing.${part}`) }}</b></div>
    <ul>
      <li v-for="row in countries" :key="row.id" :class="{ 'is-home': row.is_home, 'is-nowhere': !row.country }">
        <p class="lanes__name"><bdi>{{ row.country ? saidIn(row.country, locale) : t('legal.crossBorder.dealing.noCountry') }}</bdi><small v-if="row.is_home">{{ t('legal.crossBorder.dealing.home') }}</small></p>
        <div v-for="part in used" :key="part" class="lanes__way" :class="{ 'lanes__way--none': !row[part] }">
          <span class="lanes__part">{{ t(`legal.crossBorder.dealing.${part}`) }}</span>
          <template v-if="row[part]">
            <AmountBar :metric="row[part].amount" :most="most" :hue="HUES[part]" :look="row.is_home ? 'rest' : 'full'" />
            <span class="lanes__figure"><FigureText :metric="row[part].amount" /><router-link :to="behind(part, row)">{{ counted(part, row[part]) }}</router-link></span>
          </template>
          <span v-else class="lanes__none">{{ t('legal.crossBorder.dealing.none') }}</span>
        </div>
      </li>
    </ul>
    <p v-for="part in unused" :key="part" class="lanes__unused">{{ t(`legal.crossBorder.dealing.${part}`) }}: {{ t('legal.crossBorder.dealing.none') }}</p>
  </div>
</template>

<style scoped>
.lanes { container-type: inline-size; font-size: var(--type-1); line-height: var(--leading-body); }
.lanes__heads, li { display: grid; grid-template-columns: 11rem repeat(var(--ways), minmax(0, 1fr)); gap: var(--space-2) var(--space-5); }
.lanes__heads b { font-weight: var(--weight-word); color: var(--text-2); }
ul { margin: 0; padding: 0; list-style: none; }
li { align-items: center; padding-block: var(--space-3); }
li + li { border-block-start: 1px solid var(--line); }
.lanes__name { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.is-nowhere .lanes__name { color: var(--amber-ink); }
small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.lanes__way { display: grid; gap: var(--space-1); min-inline-size: 0; }
.lanes__figure { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); }
.lanes__figure a { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); text-underline-offset: 4px; }
.lanes__none, .lanes__unused { color: var(--text-2); }
.lanes__unused { margin: var(--space-3) 0 0; }
.lanes__part { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
@container (max-width: 640px) {
    .lanes__heads { display: none; }
    li { grid-template-columns: minmax(0, 1fr); padding-block: var(--space-4); }
    .lanes__part { position: static; inline-size: auto; block-size: auto; clip-path: none; color: var(--text-2); }
    .lanes__way--none { display: flex; gap: var(--space-2); }
}
</style>
