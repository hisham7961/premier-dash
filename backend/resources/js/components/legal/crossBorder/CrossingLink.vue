<script setup>
/*
 * From an invoice to what is recorded about the border it crossed. The center lists documents with
 * a party abroad, so this is the way to a sale at home whose goods were sent somewhere else.
 */
import { computed, onMounted } from 'vue';
import { useI18n } from '../../../i18n/index.js';
import { useLegalEntityStore } from '../../../stores/legalEntities.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';

const props = defineProps({ invoice: { type: Object, required: true } });

const { t, locale } = useI18n();
const directory = useLegalEntityStore();
onMounted(directory.ensure);

/* The entities whose books this invoice is in, by a link somebody verified. */
const holders = computed(() => directory.rows.filter((entity) => entity.company_links
    .some((link) => link.company_id === props.invoice.company_id && link.link_state === 'verified')));
</script>

<template>
  <p v-if="invoice.state === 'posted' && holders.length > 0" class="crossing">
    <router-link v-for="entity in holders" :key="entity.id" :to="{ path: `/legal/cross-border/documents/${invoice.id}`, query: { entity: entity.id } }">
      {{ holders.length === 1 ? t('legal.crossBorder.supply.fromInvoice') : t('legal.crossBorder.supply.fromInvoiceOf', { who: asWritten(inLocale(entity, 'name', locale)) }) }}
    </router-link>
  </p>
</template>

<style scoped>
.crossing { display: flex; flex-wrap: wrap; gap: 4px 20px; margin: 14px 0 0; font-size: 13.5px; }
.crossing a { font-weight: 600; color: var(--brand-ink); text-decoration: none; }
.crossing a:hover { text-decoration: underline; }
</style>
