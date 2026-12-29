<script setup>
/*
 * Things that fall due, as lines on a block of colour: what it is, what happens to it and how far off the day is. Each opens where
 * it is dealt with. The area is named only where the dates come from several.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { placeOfDue, said } from '../../../lib/compliance.js';
import { formatDate, formatNumber } from '../../../lib/format.js';

const props = defineProps({
    items: { type: Array, required: true },
    /** Names of the areas by key, or null where all of it is one area's. */
    areas: { type: Object, default: null },
    workspace: { type: String, required: true },
    entity: { type: Number, required: true },
});

const { t, tn, locale } = useI18n();

function far(days) {
    if (days === 0) return t('legal.compliance.due.today');
    const n = Math.abs(days);

    return isolateFigures(tn(days < 0 ? 'legal.compliance.due.daysAgo' : 'legal.compliance.due.inDays', n, { n: formatNumber(n, { locale: locale.value }) }));
}

const lines = computed(() => props.items.map((item) => ({
    key: item.key,
    to: placeOfDue(item, props.workspace, props.entity),
    title: said(item, locale.value, 'title'),
    far: far(item.days_left),
    event: said(item, locale.value, 'event'),
    on: formatDate(item.due_on, locale.value),
    byLaw: item.set_by_law && item.subject !== 'record',
    area: props.areas?.[item.module] ?? null,
    owner: item.owner?.name ?? null,
})));
</script>

<template>
  <ul class="dues">
    <li v-for="line in lines" :key="line.key">
      <router-link :to="line.to" class="dues__what"><bdi>{{ line.title }}</bdi></router-link>
      <span class="dues__far">{{ line.far }}</span>
      <span class="dues__about">
        <span>{{ line.event }} <bdi>{{ line.on }}</bdi></span>
        <span v-if="line.byLaw">{{ t('legal.compliance.due.setByLaw') }}</span>
        <span v-if="line.area">{{ line.area }}</span>
        <bdi v-if="line.owner">{{ line.owner }}</bdi>
        <span v-else>{{ t('legal.compliance.nobody') }}</span>
      </span>
    </li>
  </ul>
</template>

<style scoped>
.dues { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.dues li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: 0 var(--space-3); }
.dues__what { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.dues__what:hover { text-decoration: underline; }
.dues__far { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); white-space: nowrap; }
.dues__about { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
