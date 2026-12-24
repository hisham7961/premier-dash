<script setup>
/*
 * What a company's own books say, for one kept outside Odoo: income and expenses from the entries
 * its accountant sent, in each currency they are written in and never put together.
 */
import { computed } from 'vue';
import FigureStrip from '../../FigureStrip.vue';
import PageSection from '../../PageSection.vue';
import { formatDateRange } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ books: { type: Object, required: true } });

const { t, locale } = useI18n();
const inEach = computed(() => (props.books.currencies ?? []).map((one) => ({
    currency: one.currency,
    figures: ['income', 'expenses', 'net'].map((key) => ({ key, label: t(`legal.twin.own.${key}`), metric: one[key], kind: 'money', signed: key === 'net' })),
    span: formatDateRange(one.first_on, one.last_on, locale.value),
})));
</script>

<template>
  <!-- No books of its own is the usual case for a company on Odoo, and says nothing. -->
  <PageSection v-if="books.state !== 'none'" :title="t('legal.twin.own.title')" :subtitle="t('legal.twin.own.body')">
    <template v-if="books.state === 'read'">
      <div v-for="one in inEach" :key="one.currency" class="own">
        <FigureStrip :figures="one.figures" basis />
        <p class="own__span">{{ t('legal.twin.own.span', { span: one.span }) }}</p>
      </div>
    </template>
    <p v-else class="own__none">{{ t(`legal.twin.own.state.${books.state}`) }}</p>
  </PageSection>
</template>

<style scoped>
.own + .own { margin-block-start: 12px; }
.own__span { margin: 6px 0 0; font-size: 13px; color: var(--text-muted); }
.own__none { margin: 0; padding: 12px 16px; border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
</style>
