<script setup>
/*
 * What is confirmed wrong and still open: duties shown not to be met, and critical risks a person or
 * an authority has confirmed.
 *
 * On the signal, beside the share and outside every filter. A share can be high while one of these stands, and a filter
 * that hid one would look exactly like its being over.
 */
import DueDay from '../DueDay.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { comma, placeAndPeriod, said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useMayAct } from '../../../composables/useMayAct.js';
import { useOpenable } from '../../../composables/useOpenable.js';

defineProps({
    /** The `confirmed_critical` block of an answer. */
    findings: { type: Object, default: null },
    /** Name the entity on each line, where the answer covers more than one. */
    named: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const opens = useOpenable();
/** On lime for whoever can do something about it, on coral for whoever may only read of it. */
const mayAct = useMayAct();

/** A risk's own words can name people, so it is called what it is and read where they may be. */
const titleOf = (item) => (item.kind === 'risk' ? t('legal.duty.confirmedRisk') : said(item.title, locale.value));
const whereAndWhen = (item) => (item.kind === 'risk'
    ? inLocale(item.place, 'name', locale.value)
    : placeAndPeriod(inLocale(item.place, 'name', locale.value), item.period_key, { t, locale: locale.value }));
const address = (item) => ({
    path: item.kind === 'obligation' ? `/legal/status/${item.id}` : `/legal/risks/${item.id}`,
    query: { entity: item.legal_entity?.id },
});
</script>

<template>
  <section v-if="findings?.count > 0" class="found" :class="mayAct ? 'on-signal' : 'block block--coral'" :aria-label="t('legal.duty.confirmed')"><div>
    <h2 class="found__title">{{ t('legal.duty.confirmed') }}</h2>
    <ul class="found__list">
      <li v-for="item in findings.items" :key="`${item.kind}-${item.id}`" class="found__item">
        <router-link v-if="opens(address(item))" :to="address(item)" class="found__name">{{ titleOf(item) }}</router-link>
        <p v-else class="found__name">{{ titleOf(item) }}</p>
        <p class="found__line">
          <template v-if="named"><bdi>{{ inLocale(item.legal_entity, 'name', locale) }}</bdi>{{ comma(locale) }}</template>
          <span v-if="whereAndWhen(item)">{{ isolateFigures(whereAndWhen(item)) }}</span>
        </p>
        <p v-if="item.because" class="found__line">{{ said(item.because, locale) }}</p>
        <p v-if="item.due_on" class="found__due"><span>{{ t('legal.duty.due') }}</span> <DueDay :on="item.due_on" /></p>
      </li>
    </ul>
    <p v-if="findings.count > findings.listed" class="found__line figures">{{ tn('legal.duty.confirmedMore', findings.count - findings.listed) }}</p>
    <p class="found__note">{{ t('legal.duty.confirmedNote') }}</p>
  </div></section>
</template>

<style scoped>
.found { flex: 1 1 auto; padding: var(--space-5); border-radius: var(--corner-tile); }
.found > div { display: flex; flex-direction: column; gap: var(--space-4); block-size: 100%; }
.found__title { margin: 0; font-size: var(--type-1); line-height: var(--leading-head); font-weight: 500; }
/* Beside a taller piece the findings share its height, and none of it stands empty under them. */
.found__list { flex: 1 1 auto; align-content: space-evenly; display: grid; gap: var(--space-4) var(--space-6); grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); margin: 0; padding: 0; list-style: none; }
.found__item { min-width: 0; }
.found__name { margin: 0; font-size: var(--type-3); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.found__line { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.found__due { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.found__due > span:first-child { color: var(--text-3); }
.found__note { margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (max-width: 640px) { .found { padding: var(--space-4); } }
</style>
