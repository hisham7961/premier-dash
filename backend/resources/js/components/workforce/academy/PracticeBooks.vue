<script setup>
/* The books of the invented company, which the right answer of an exercise is worked out from by hand. */
import DataTable from '../../DataTable.vue';
import { computed } from 'vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ companies: { type: Array, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.exercises.${key}`);
const story = computed(() => [{ key: 'on', label: word('day') }, { key: 'what', label: word('what') }, { key: 'amount', label: word('amount'), align: 'end' }]);
const goods = computed(() => [{ key: 'name', label: word('sold') }, { key: 'price', label: word('price'), align: 'end' }, { key: 'cost', label: word('cost'), align: 'end' }]);
</script>

<template>
  <div class="books">
    <p>{{ word('booksNote') }}</p>
    <section v-for="one in companies" :key="one.name.en">
      <h4><bdi>{{ one.name[locale] }}</bdi></h4>
      <DataTable :columns="goods" :rows="one.products" row-key="code">
        <template #cell-name="{ row }"><bdi>{{ row.name }}</bdi></template>
        <template #cell-price="{ row }"><bdi class="figures">{{ row.price }} {{ one.currency }}</bdi></template>
        <template #cell-cost="{ row }"><bdi class="figures">{{ row.cost }} {{ one.currency }}</bdi></template>
      </DataTable>
      <DataTable :columns="story" :rows="one.rows.map((row, at) => ({ ...row, id: at }))" row-key="id">
        <template #cell-on="{ row }"><bdi>{{ formatDate(row.on, locale) }}</bdi></template>
        <template #cell-what="{ row }">{{ isolateFigures(row.what[locale]) }}</template>
        <template #cell-amount="{ row }"><bdi class="figures">{{ row.amount }} {{ one.currency }}</bdi></template>
      </DataTable>
    </section>
  </div>
</template>

<style scoped>
.books, .books section { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.books p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.books h4 { margin: 0; font-size: var(--type-2); }
</style>
