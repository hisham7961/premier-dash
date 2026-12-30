<script setup>
/*
 * The house an adviser is a guest in: its name, what they are here for and how long it still stands open to them, with everything that went
 * between the two along the days of the engagement.
 */
import { computed } from 'vue';
import BetweenUs from '../advisors/BetweenUs.vue';
import DaysAway from '../DaysAway.vue';
import FactList from '../FactList.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `data` of the adviser's own start. */
    held: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);
const facts = computed(() => [
    { key: 'purpose', label: t('legal.adviser.engage.purpose'), value: props.held.purpose },
    { key: 'contacts', label: t('legal.portal.contacts'), value: formatList(props.held.contacts.map((one) => one.name), locale.value) },
]);
</script>

<template>
  <Tile rank="lead" :title="t('legal.portal.house.title')" :grips="grips" :wide="12" class="house">
    <p class="house__name"><bdi>{{ asWritten(inLocale(held.entity, 'name', locale)) }}</bdi></p>
    <p class="house__days">
      <span>{{ inLocale(held.discipline_label, 'name', locale) }}</span>
      <span>{{ t('legal.portal.lead.ends') }} <DaysAway :on="held.until" :soon="14" /></span>
    </p>
    <p v-if="held.reviews.length === 0" class="house__none">{{ t('legal.portal.lead.nothing') }}</p>
    <BetweenUs :engagement="held" :today="today()" own class="house__between" />
    <div class="house__ends"><bdi>{{ day(held.from) }}</bdi><bdi>{{ day(held.until) }}</bdi></div>
    <FactList :facts="facts" />
  </Tile>
</template>

<style scoped>
.house p { margin: 0; overflow-wrap: anywhere; }
.house .house__name { max-inline-size: 22ch; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.house .house__days { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin-block: var(--space-2) var(--space-4); font-size: var(--type-2); color: var(--text-2); }
.house .house__none { margin-block-end: var(--space-4); font-size: var(--type-4); font-weight: var(--weight-name); }
/* Time runs from left to right in both languages. */
.house__ends { display: flex; justify-content: space-between; gap: var(--space-3); margin-block: var(--space-1) var(--space-5); font-size: var(--type-0); color: var(--text-3); direction: ltr; }
</style>
