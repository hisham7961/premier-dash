<script setup>
/*
 * The related parties of a company, a line each on the piece that leads: who it is and why it is one, and beside it what was
 * done with it in the period by kind, each a band on the scale of the largest of its currency. A party a person has reviewed
 * against a paper says so under its name; those nobody reviewed are named beside this, each with its act.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import MoneyText from '../../MoneyText.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { asFigure } from '../../../lib/crossBorder.js';
import { isolateFigures } from '../../figureText.js';
import { periodText, provenanceOf, provenanceTone } from '../../../lib/records.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    parties: { type: Array, required: true },
    /** What was done with them is kept in books nobody has connected, and is not known. */
    bookless: { type: Boolean, default: false },
});
const { t, tn, locale } = useI18n();

/** What came in is earned, what went out is spent. */
const HUES = { sold: 'violet', received: 'azure', bought: 'amber', paid: 'coral' };
const most = computed(() => props.parties.flatMap(({ dealings }) => dealings).reduce((all, { amount }) => (amount ? { ...all, [amount.currency]: Math.max(all[amount.currency] ?? 0, Math.abs(Number(amount.amount))) } : all), {}));
const part = ({ amount }) => `${Math.max(2, (Math.abs(Number(amount.amount)) / (most.value[amount.currency] || 1)) * 100)}%`;
const page = (row) => `/legal/cross-border/related-parties/${row.id}`;
</script>

<template>
  <ul class="parties">
    <li v-for="row in parties" :key="row.id">
      <div class="who">
        <OpenableName class="who__name" :to="page(row)"><bdi>{{ row.name ?? t('legal.crossBorder.party.withheld') }}</bdi></OpenableName>
        <p>{{ t(`legal.crossBorder.party.basis.${row.basis}`) }}</p>
        <p v-if="row.basis_note" class="under"><bdi>{{ row.basis_note }}</bdi></p>
        <p class="under">{{ isolateFigures(periodText(row, { t, locale })) }}</p>
        <StatusChip v-if="row.is_confirmed" :tone="provenanceTone(row)" :label="t(`legal.shared.${provenanceOf(row)}`)" />
      </div>
      <dl v-if="row.dealings.length > 0" class="done">
        <div v-for="one in row.dealings" :key="`${one.flow}-${one.currency}`">
          <dt>{{ t(`legal.crossBorder.flow.${one.flow}`) }}</dt>
          <dd>
            <MoneyText v-if="one.amount" :metric="asFigure(one.amount)" />
            <template v-else>{{ isolateFigures(tn('legal.crossBorder.ledger.is', one.count)) }}</template>
          </dd>
          <span v-if="one.amount" class="done__way" aria-hidden="true"><Stretch :hue="HUES[one.flow] ?? 'graphite'" :style="{ inlineSize: part(one) }" /></span>
        </div>
      </dl>
      <p v-else class="under">{{ t(bookless ? 'legal.crossBorder.supply.notSaid' : 'legal.crossBorder.party.nothingDone') }}</p>
    </li>
  </ul>
</template>

<style scoped>
.parties { container-type: inline-size; display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.parties > li { display: grid; gap: var(--space-3) var(--space-5); min-width: 0; }
.parties p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.who { display: grid; justify-items: start; align-content: start; min-width: 0; }
.who__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); overflow-wrap: anywhere; }
.parties .under { color: var(--text-3); }
.done { display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.done > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-3); }
.done dt { color: var(--text-2); }
.done dd { margin: 0; font-weight: var(--weight-name); }
.done__way { flex: 1 0 100%; block-size: 20px; }
.done__way > :deep(*) { block-size: 100%; }
@container (min-width: 40rem) { .parties > li { grid-template-columns: minmax(0, 17rem) minmax(0, 1fr); } }
</style>
