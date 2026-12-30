<script setup>
/*
 * The batches the open cases are about, on the coral of what is at risk: each by its name. One the books
 * do not hold says so, for somebody has to ask where it is; a case that names none says that too.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

/** So few are read by name at once, and their names are the figure. */
const FEW = 3;

const props = defineProps({
    /** Cases that are open. */
    rows: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});
const near = defineModel('near', { type: Number, default: null });
const { t, locale } = useI18n();

const batches = computed(() => props.rows.flatMap((row) => row.batches.map(({ batch, in_the_books: isHeld }) => ({
    key: `${row.id}-${batch}`, case: row.id, batch, isHeld,
}))));
const count = computed(() => new Set(props.rows.flatMap((row) => row.batches.map(({ batch }) => `${row.product_id}-${batch}`))).size);
const unnamed = computed(() => props.rows.filter((row) => row.batches.length === 0));
</script>

<template>
  <Tile :title="t('legal.products.recalls.concerned')" hue="coral" :grips="grips" :wide="12">
    <div class="lots">
      <p v-if="count > FEW" class="lots__count">{{ formatNumber(count, { locale }) }}</p>
      <ul :class="{ 'is-large': batches.length + unnamed.length <= FEW }">
        <li v-for="one in batches" :key="one.key" :class="{ 'is-quiet': near !== null && near !== one.case }" @pointerenter="near = one.case" @pointerleave="near = null">
          <b><bdi>{{ one.batch }}</bdi></b> <span v-if="!one.isHeld">{{ t('legal.products.recalls.strange') }}</span>
        </li>
        <li v-for="one in unnamed" :key="one.id" :class="{ 'is-quiet': near !== null && near !== one.id }" @pointerenter="near = one.id" @pointerleave="near = null">
          <b><bdi>{{ one.title }}</bdi></b> <span>{{ t('legal.products.recalls.noBatch') }}</span>
        </li>
      </ul>
    </div>
  </Tile>
</template>

<style scoped>
.lots { display: grid; gap: var(--space-4); }
.lots__count { margin: 0; font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.lots ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: var(--space-3) var(--space-5); margin: 0; padding: 0; list-style: none; }
.lots li { display: grid; font-size: var(--type-1); line-height: var(--leading-body); transition: opacity var(--time-quick); }
.lots li.is-quiet { opacity: 0.55; }
.lots b { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.lots .is-large { grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.lots .is-large b { font-size: var(--type-5); line-height: var(--leading-head); }
.lots .is-large span { font-size: var(--type-2); }
</style>
