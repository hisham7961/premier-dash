<script setup>
/*
 * What moves the profit of the books to the profit that is taxed: a post in the middle for the books, what is put back to one side of
 * it and what is left out to the other, all on one scale. What is not settled is hatched, and where nobody put an amount to it it has
 * no size. Each side has the act that adds to it.
 */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ direction, title, about, none, rows: [{ key, name, value, currency, isOpen }] }]`: the first is put back, the second left out. */
    sides: { type: Array, required: true },
});

const { t } = useI18n();
const sizeOf = ({ value }) => (value === null ? null : Math.abs(Number(value)));
const most = computed(() => Math.max(...props.sides.flatMap(({ rows }) => rows.map(sizeOf)), 0) || 1);
const drawn = computed(() => props.sides.map((side) => ({ ...side, rows: side.rows.map((row) => ({ ...row, share: sizeOf(row) === null ? null : (sizeOf(row) / most.value) * 100 })) })));
</script>

<template>
  <div class="ways">
    <section v-for="side in drawn" :key="side.direction" class="side" :class="`side--${side.direction}`">
      <h3>{{ side.title }}</h3>
      <p>{{ side.rows.length > 0 ? side.about : side.none }}</p>
      <div v-for="row in side.rows" :key="row.key" class="one">
        <svg aria-hidden="true" :style="{ inlineSize: row.share === null ? '34%' : `max(8px, ${row.share}%)` }"><rect width="100%" height="100%" rx="10" :fill="row.isOpen ? 'url(#hatch-sky)' : 'var(--sky)'" /></svg>
        <span><bdi>{{ row.name }}</bdi></span> <b v-if="row.value !== null"><MoneyText :value="row.value" :currency="row.currency" /></b><b v-else>{{ t('metric.unavailable') }}</b>
      </div>
      <div class="act"><slot name="act" :side="side" /></div>
    </section>
  </div>
</template>

<style scoped>
.ways { display: grid; grid-template-columns: 1fr 1fr; align-items: stretch; }
.side { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; padding-inline: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.side h3, .side p { margin: 0; }
.side h3 { font-size: var(--type-2); font-weight: var(--weight-name); }
.side p { color: var(--text-2); }
/* The books stand in the middle: what is put back grows out of them forwards, what is left out backwards. */
.side--added_back { order: 2; padding-inline-end: 0; border-inline-start: 3px solid var(--text); }
.side--left_out { order: 1; align-items: flex-end; padding-inline-start: 0; text-align: end; }
.one { inline-size: 100%; }
.one svg { display: block; block-size: 32px; margin-block-end: var(--space-1); }
.side--left_out .one svg { margin-inline-start: auto; }
.one span { color: var(--text-2); }
.one b { font-weight: var(--weight-figure); }
.act { margin-block-start: auto; padding-block-start: var(--space-2); }
.act:empty { display: none; }
@media (max-width: 640px) { .side { padding-inline: var(--space-3); } }
</style>
