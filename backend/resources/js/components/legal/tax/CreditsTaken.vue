<script setup>
/*
 * What the credits on the register do to one tax: what was taken and what is left, each credit with
 * why it counts or does not, and the limit an approved rule sets for tax paid in other countries.
 */
import { computed } from 'vue';
import FigureStrip from '../../FigureStrip.vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import { creditFigures } from '../../../lib/otherTaxes.js';
import { creditRows, limitRows } from '../../../lib/taxCredits.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `credits` of a tax, as the tax position and the other taxes answer it. */
    held: { type: Object, default: null },
    /** Whose credits they are, where a page shows those of more than one tax. */
    title: { type: String, default: null },
});

const { t, locale } = useI18n();
const figures = computed(() => creditFigures(props.held, t));
const rows = computed(() => [creditRows, limitRows].flatMap((of) => of(props.held, { t, locale: locale.value })));
</script>

<template>
  <PageSection v-if="figures.length > 0" :title="title ?? t('legal.otherTax.credits')">
    <FigureStrip :figures="figures" basis />
    <RowList v-if="rows.length > 0" class="each" :rows="rows">
      <template #aside="{ row }"><MoneyText class="each__amount" :metric="row.metric" /></template>
    </RowList>
    <OpenableLink class="open" :to="{ name: 'legal.taxLedger.register', params: { register: 'credits' } }">{{ t('legal.otherTax.credit.open') }}</OpenableLink>
  </PageSection>
</template>

<style scoped>
.each { margin-block-start: var(--space-3); }
.each__amount { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.open { display: inline-block; margin-block-start: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
