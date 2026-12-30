<script setup>
/* The companies that are only planned, beside those that stand: which they are, and that none of them owes anything or is counted. */
import OpenableLink from '../OpenableLink.vue';
import Stretch from '../../marks/Stretch.vue';
import Tile from '../../layout/Tile.vue';
import { nameOf, whereOf } from '../../../lib/entityWords.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { partPath } from '../../../lib/entityParts.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    companies: { type: Array, required: true },
    /** What being planned means for the counts. Not said over a list somebody has narrowed. */
    about: { type: Boolean, default: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
/** Where it is to be, and the money its books are to be kept in. */
const aboutOf = (row) => inOneLine([whereOf(row, locale.value), row.functional_currency], locale.value);
</script>

<template>
  <Tile :title="t('legal.entities.source.planned')" :wide="12" :grips="grips">
    <ul class="ahead">
      <li v-for="row in companies" :key="row.id">
        <Stretch class="ahead__edge" look="open" hue="graphite" :round="4" />
        <OpenableLink :to="partPath(row.id, 'standing')"><bdi>{{ nameOf(row, locale) }}</bdi></OpenableLink>
        <span v-if="aboutOf(row)">{{ aboutOf(row) }}</span>
      </li>
    </ul>
    <p v-if="about" class="ahead__about">{{ t('legal.entities.plannedBody') }}</p>
  </Tile>
</template>

<style scoped>
.ahead { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.ahead li { display: grid; justify-items: start; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.ahead__edge { inline-size: var(--space-6); block-size: 10px; margin-block-end: var(--space-2); }
.ahead a { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; }
.ahead a:hover { text-decoration: underline; }
.ahead__about { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
