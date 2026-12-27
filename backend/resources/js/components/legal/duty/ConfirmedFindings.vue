<script setup>
/*
 * What is confirmed wrong and still open: duties shown not to be met, and critical risks a person or
 * an authority has confirmed.
 *
 * Above every share and every filter. A share can be high while one of these stands, and a filter
 * that hid one would look exactly like its being over.
 */
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { comma, placeAndPeriod, said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

defineProps({
    /** The `confirmed_critical` block of an answer. */
    findings: { type: Object, default: null },
    /** Name the entity on each line, where the answer covers more than one. */
    named: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const opens = useOpenable();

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
  <section v-if="findings?.count > 0" class="found" :aria-label="t('legal.duty.confirmed')">
    <header class="found__head">
      <h2 class="found__title">{{ t('legal.duty.confirmed') }}</h2>
      <p class="found__note">{{ t('legal.duty.confirmedNote') }}</p>
    </header>
    <ul class="found__list">
      <li v-for="item in findings.items" :key="`${item.kind}-${item.id}`" class="found__item">
        <div class="found__what">
          <router-link v-if="opens(address(item))" :to="address(item)" class="found__name">{{ titleOf(item) }}</router-link>
          <p v-else class="found__name">{{ titleOf(item) }}</p>
          <p class="found__line">
            <template v-if="named"><bdi>{{ inLocale(item.legal_entity, 'name', locale) }}</bdi>{{ comma(locale) }}</template>
            <span v-if="whereAndWhen(item)">{{ isolateFigures(whereAndWhen(item)) }}</span>
          </p>
          <p v-if="item.because" class="found__line">{{ said(item.because, locale) }}</p>
        </div>
        <p v-if="item.due_on" class="found__due">
          {{ t('legal.duty.due') }}: <bdi>{{ formatDate(item.due_on, locale) }}</bdi>
        </p>
      </li>
    </ul>
    <p v-if="findings.count > findings.listed" class="found__more figures">{{ tn('legal.duty.confirmedMore', findings.count - findings.listed) }}</p>
  </section>
</template>

<style scoped>
.found {
    overflow: hidden;
    background: var(--surface);
    border: 1px solid var(--danger);
    border-radius: var(--radius-lg);
}
.found__head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--space-1) var(--space-3);
    padding: var(--space-3) var(--space-4);
    background: var(--danger-tint);
}
.found__title { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: 500; color: var(--danger-text); }
.found__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.found__list { margin: 0; padding: 0; list-style: none; }
.found__item {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--space-2) var(--space-5);
    padding: var(--space-4) var(--space-4);
    border-block-start: 1px solid var(--border);
}
.found__what { flex: 1 1 20rem; min-width: 0; }
.found__name {
    margin: 0;
    font-weight: 500;
    line-height: var(--leading-body);
    color: var(--text);
    text-decoration-color: var(--border-control);
    text-underline-offset: 4px;
}
a.found__name:hover { color: var(--brand-ink); }
.found__line { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.found__due { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.found__more { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-1); color: var(--text-muted); border-block-start: 1px solid var(--border); }
</style>
