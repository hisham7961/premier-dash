<script setup>
/*
 * The papers that stand behind a record: the invoices raised against an order, the deliveries that moved its goods,
 * what settled a bill. Each one opens at its own address.
 *
 *     <Related :title="t('orders.relatedInvoices')" :told="order.invoices" :items="invoiceRows" :nothing="t('…')">
 *         <template #figure="{ item }"><FigureText … /></template>
 *     </Related>
 *
 * The server says whether it may tell: `{ state, reason, reason_ar, documents }`. Where it would not, its own sentence
 * stands in the place of the list — an empty list would read as "there were none", which is a different fact and
 * sometimes the opposite one.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import RowLine from './RowLine.vue';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** What the server answered about these papers: `{ state, reason, reason_ar, documents }`. */
    told: { type: Object, default: null },
    /** The documents as this page reads them: `[{ key, name, mark, when, standing, to }]`. */
    items: { type: Array, default: () => [] },
    /** Said where the server told and there were none. */
    nothing: { type: String, required: true },
});

const { locale } = useI18n();
const openable = useOpenable();
const withheld = computed(() => (props.told !== null && props.told.state !== undefined && props.told.state !== 'ok'
    ? (locale.value === 'ar' ? props.told.reason_ar || props.told.reason : props.told.reason || props.told.reason_ar) || null
    : null));
</script>

<template>
  <div class="rel">
    <p v-if="withheld" class="rel__withheld">{{ withheld }}</p>
    <p v-else-if="items.length === 0" class="rel__nothing">{{ nothing }}</p>
    <ul v-else class="rel__list" :aria-label="title">
      <li v-for="item in items" :key="item.key">
        <component :is="openable(item.to) ? RouterLink : 'div'" :to="openable(item.to)" class="rel__row">
          <RowLine :name="item.name" :mark="item.mark" :when="item.when" :standing="item.standing ?? []">
            <slot name="figure" :item="item" />
          </RowLine>
        </component>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.rel { min-width: 0; }
.rel__withheld, .rel__nothing { margin: 0; font-size: var(--type-1); color: var(--text-2); line-height: var(--leading-body); }
.rel__list { margin: 0; padding: 0; list-style: none; }
/* The papers stand apart by the room between them: a part of a record is no ledger page. */
.rel__row { display: block; padding-block: var(--space-3); color: inherit; text-decoration: none; }
.rel__list li + li .rel__row { padding-block-start: var(--space-4); }
a.rel__row:hover :deep(.line__name) { text-decoration: underline; }
</style>
