<script setup>
/*
 * Agreements between related companies, each on a plate: what was promised is read first, the rate or the way it is worked out,
 * then with whom and in which direction, and at its foot what its file lacks. One that lacks nothing says so in teal.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import { agreementName, termFacts } from '../../../lib/agreements.js';
import { companyOf } from '../../../lib/everyCompany.js';
import { isolateFigures } from '../../figureText.js';
import { periodText } from '../../../lib/records.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    /** `(row) => address` */
    page: { type: Function, required: true },
    several: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const word = (key) => t(`legal.crossBorder.agreement.${key}`);

const nameOf = (party) => (party === null ? word('nobody') : party.name ?? t('legal.crossBorder.party.withheld'));
const plates = computed(() => props.rows.map((row) => {
    const terms = termFacts(row, { t, locale: locale.value });
    const large = terms.find(({ value }) => String(value).includes('%') || String(value).includes('٪')) ?? null;

    return { row, large, terms: terms.filter((term) => term !== large).slice(0, 2), title: agreementName(row, t) };
}));
</script>

<template>
  <ul class="plates">
    <li v-for="{ row, large, terms, title } in plates" :key="row.id">
      <Tile :title="title" :to="page(row)" :wide="12" :level="3">
        <p v-if="!row.title_withheld" class="kind">{{ word(`kind.${row.kind}`) }}</p>
        <p v-if="large" class="large">{{ isolateFigures(large.value) }}</p>
        <p v-for="term in terms" :key="term.key" class="term">{{ isolateFigures(term.value) }}</p>
        <p class="with">{{ word(`side.${row.our_side}`) }}<br><b><bdi>{{ nameOf(row.party) }}</bdi></b></p>
        <p v-if="several" class="kind"><bdi>{{ companyOf(row, locale) }}</bdi></p>
        <p class="kind">{{ isolateFigures(periodText(row, { t, locale })) }}</p>
        <div class="foot">
          <p class="stands" :class="{ 'is-whole': row.status === 'documented' }">{{ word(`status.${row.status}`) }}</p>
          <ul v-if="row.missing.length > 0"><li v-for="purpose in row.missing" :key="purpose">{{ word(`purpose.${purpose}`) }}</li></ul>
        </div>
      </Tile>
    </li>
  </ul>
</template>

<style scoped>
.plates { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); gap: var(--frame-gap); margin: 0; padding: 0; list-style: none; }
.plates > li { display: grid; min-width: 0; }
.kind { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.large { margin: var(--space-3) 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.term { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.with { margin: var(--space-3) 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.with b { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.foot { margin-block-start: auto; padding-block-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.foot ul { margin: 0; padding: 0; list-style: none; color: var(--text-2); }
.stands { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--warning-text); }
.stands.is-whole { color: var(--teal-ink, var(--text)); }
</style>
