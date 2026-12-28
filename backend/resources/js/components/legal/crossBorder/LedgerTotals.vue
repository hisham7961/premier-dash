<script setup>
/* What one side recorded of one kind of movement: a figure for each set of books and each currency. */
import MoneyText from '../../MoneyText.vue';
import { isolateFigures } from '../../figureText.js';
import { asFigure } from '../../../lib/crossBorder.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    totals: { type: Array, required: true },
    /** Whether a side is kept in more than one set of books, so that each has to be named. */
    named: { type: Boolean, default: false },
});

const { t, tn } = useI18n();
</script>

<template>
  <ul v-if="totals.length > 0" class="totals">
    <li v-for="row in totals" :key="`${row.odoo_connection.id}-${row.currency}`">
      <MoneyText v-if="row.recorded" :metric="asFigure(row.recorded)" />
      <span class="under">{{ isolateFigures(tn('legal.crossBorder.ledger.is', row.count)) }}</span>
      <span v-if="named" class="under"><bdi>{{ row.odoo_connection.name }}</bdi></span>
    </li>
  </ul>
  <span v-else class="under">{{ t('legal.crossBorder.ledger.nothing') }}</span>
</template>

<style scoped>
.totals { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
</style>
