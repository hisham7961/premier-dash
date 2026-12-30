<script setup>
/*
 * What crosses a border again and again and has no document of its own, a line each: its name, its way with the ends nobody named left
 * open, and what it came to. A way that is not settled says what is missing.
 */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import WayMark from './WayMark.vue';
import { isolateFigures } from '../../figureText.js';
import { amidLine, inOneLine } from '../../../lib/bilingual.js';
import { missingText, routeText, wayOf } from '../../../lib/crossBorder.js';
import { periodText } from '../../../lib/records.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    kinds: { type: Array, required: true },
    entity: { type: Number, default: null },
    mayWrite: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['describe']);
const { t, locale } = useI18n();
</script>

<template>
  <Tile :title="t('legal.crossBorder.supply.classes')" :grips="grips" :wide="12">
    <template v-if="mayWrite" #acts><UiButton size="sm" @click="$emit('describe')">{{ t('legal.crossBorder.supply.describeClass') }}</UiButton></template>
    <p v-if="kinds.length === 0" class="none">{{ t('legal.crossBorder.supply.noClasses') }}</p>
    <template v-else>
      <ul class="kinds">
        <li v-for="one in kinds" :key="one.id">
          <WayMark v-bind="wayOf(one)" />
          <div>
            <router-link class="kinds__name" :to="{ path: `/legal/cross-border/classes/${one.id}`, query: { entity } }"><bdi>{{ one.title }}</bdi></router-link>
            <p>{{ isolateFigures(inOneLine([t(`legal.crossBorder.direction.${one.direction}`), amidLine(missingText(one.missing, { t, locale })) || routeText(one.countries, { t, locale })], locale)) }}</p>
            <p>{{ isolateFigures(periodText(one, { t, locale })) }}</p>
          </div>
        </li>
      </ul>
      <p class="none">{{ t('legal.crossBorder.supply.classesNote') }}</p>
    </template>
  </Tile>
</template>

<style scoped>
.kinds { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.kinds > li { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-4); }
.kinds > li > :first-child { margin-block-start: var(--space-2); }
.kinds p { margin: 0; color: var(--text-2); }
.kinds__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; }
.kinds__name:hover { text-decoration: underline; }
.none { margin: auto 0 0; padding-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
