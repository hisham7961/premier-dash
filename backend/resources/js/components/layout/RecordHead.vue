<script setup>
/*
 * The first screen of a record: what it is, where it stands, and what to do about it.
 *
 *     <RecordHead :kind="t('orders.number')" :name="order.number" :under="order.customer.name"
 *                 :figure-label="t('orders.amount')" back-to="/orders" :back-label="t('orders.title')">
 *         <template #figure><FigureText … /></template>
 *         <template #standing><Progression … /></template>
 *         <template #acts>…</template>
 *     </RecordHead>
 *
 * The three answers stand together above the sheet and not as three boxes: the name and the one figure that decides
 * share the first line, where it stands runs under them, and the acts sit at the end of that line, so that what can be
 * done is seen with the state it is done from.
 *
 * `backTo` is the register this record was opened from, for a record whose register is not one of the pages of its
 * centre. Where it is — every register of sales, customers, stock and supply — the row of pages under the command bar
 * already stands on it and leads back, and a third copy of the same word under two others is noise, not a way out.
 */
import { RouterLink } from 'vue-router';
import UiIcon from '../UiIcon.vue';
import { useOpenable } from '../../composables/useOpenable.js';

defineProps({
    /** The word for this kind of record, quiet above its name. */
    kind: { type: String, default: null },
    name: { type: String, required: true },
    /** Whose it is, or where it belongs: one line. */
    under: { type: String, default: null },
    /** What the figure beside the name is. */
    figureLabel: { type: String, default: null },
    backTo: { type: [String, Object], default: null },
    backLabel: { type: String, default: null },
    level: { type: Number, default: 1 },
});

const openable = useOpenable();
</script>

<template>
  <header class="rec">
    <p v-if="backTo && openable(backTo)" class="rec__back">
      <RouterLink :to="openable(backTo)"><UiIcon name="chevron" class="rec__mark" :size="16" />{{ backLabel }}</RouterLink>
    </p>
    <div class="rec__top">
      <div class="rec__is">
        <p v-if="kind" class="rec__kind">{{ kind }}</p>
        <component :is="`h${level}`" class="rec__name"><bdi>{{ name }}</bdi></component>
        <p v-if="under" class="rec__under"><bdi>{{ under }}</bdi></p>
      </div>
      <div v-if="$slots.figure" class="rec__figure">
        <p v-if="figureLabel" class="rec__label">{{ figureLabel }}</p>
        <p class="rec__value figure-column"><slot name="figure" /></p>
      </div>
    </div>
    <div v-if="$slots.standing || $slots.acts" class="rec__row">
      <div v-if="$slots.standing" class="rec__standing"><slot name="standing" /></div>
      <div v-if="$slots.acts" class="rec__acts"><slot name="acts" /></div>
    </div>
  </header>
</template>

<style scoped>
.rec { min-width: 0; }
.rec__back { margin: 0 0 var(--space-2); font-size: var(--type-1); }
.rec__back a { display: inline-flex; align-items: center; gap: var(--space-1); min-height: 44px; color: var(--text-2); text-decoration: none; }
.rec__back a:hover { text-decoration: underline; }
html:not([dir='rtl']) .rec__mark { transform: scaleX(-1); }
.rec__top { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-3) var(--space-6); }
.rec__is { flex: 1 1 18rem; min-width: 0; }
.rec__kind { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.rec__name { margin: 0; font-size: var(--type-5); font-weight: 500; line-height: var(--leading-head); overflow-wrap: anywhere; }
.rec__under { margin: var(--space-1) 0 0; font-size: var(--type-2); color: var(--text-2); overflow-wrap: anywhere; }
.rec__figure { flex: 0 1 auto; min-width: 0; text-align: end; }
.rec__label { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.rec__value { margin: 0; font-size: var(--type-5); font-weight: 300; line-height: var(--leading-tight); white-space: nowrap; }
.rec__row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-5); margin-block-start: var(--space-4); }
.rec__standing { flex: 1 1 16rem; min-width: 0; }
.rec__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
@media (max-width: 640px) {
    .rec__name { font-size: var(--type-4); }
    .rec__value { font-size: var(--type-4); }
    .rec__figure { text-align: start; }
}
</style>
