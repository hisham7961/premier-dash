<script setup>
/*
 * What this entity sold and bought over the same days: goods, services, subscriptions, imports,
 * purchases whose tax it owes itself, orders and expenses, and its sales by category of products.
 *
 * They are the figures a rule is told. It asks for them by itself, because more than a dozen are read
 * for it and the first figure of the page does not wait for them. What was sold and what was bought stand beside each other. Where
 * nobody said what some lines were a figure is a span, and under it stands what would settle it.
 */
import { computed } from 'vue';
import ExplainNotes from '../../ExplainNotes.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import TradedLines from './TradedLines.vue';
import { crossBorder as api } from '../../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { categoryRows, tradedNotes, whyNothingIsTraded } from '../../../lib/dealings.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';

const props = defineProps({
    /** One company's books, or null for all of the entity's. */
    company: { type: [String, Number], default: null },
});

const { t, tn, locale } = useI18n();
const say = computed(() => ({ t, tn, locale: locale.value }));
const { period } = useFilingPeriod();
const traded = useEntityResource(
    (entity, signal) => api.traded(entity, { from: period.value.from, to: period.value.to, company: props.company ?? undefined }, signal),
    () => `${period.value.key} ${props.company ?? ''}`,
);

const data = computed(() => traded.data.value?.data ?? { sold: [], bought: [], categories: { is_open: false, rows: [] } });
const lines = computed(() => [...data.value.sold, ...data.value.bought]);
const nothing = computed(() => whyNothingIsTraded(lines.value, say.value));
const answered = computed(() => traded.data.value !== null && ['ready', 'loading'].includes(traded.state.value));

const sides = computed(() => ['sold', 'bought'].map((side) => ({
    side, lines: data.value[side].filter((line) => line.is_open), notes: closed(data.value[side]),
})));
const categories = computed(() => categoryRows(data.value.categories, say.value));
const byCategory = computed(() => data.value.categories.is_open && !data.value.categories.why);

/** What is not open to this reader: a line without a figure says why itself. */
const closed = (lines) => tradedNotes(lines.filter(({ amount }) => amount?.state !== 'unavailable'), say.value);

const explained = computed(() => [
    inLocale(traded.data.value?.meta, 'note', locale.value),
    ...lines.value.filter((line) => line.is_open && !line.is_part && line.source)
        .map((line) => t('legal.crossBorder.traded.about', { name: saidIn(line.called, locale.value), what: saidIn(line.source, locale.value) })),
]);
</script>

<template>
  <Sheet v-if="!answered || nothing">
    <SheetPart :title="t('legal.crossBorder.traded.title')">
      <ResourceState :resource="traded" :rows="8"><NothingYet :text="nothing" /></ResourceState>
    </SheetPart>
  </Sheet>
  <template v-else>
    <Sheet>
      <div class="sides">
        <SheetPart v-for="{ side, lines: open, notes } in sides" :key="side" :title="t(`legal.crossBorder.traded.${side}`)">
          <TradedLines v-if="open.length > 0" :lines="open" :hue="side === 'sold' ? 'sky' : 'orchid'" />
          <ListNotes :notes="notes" />
        </SheetPart>
      </div>
      <SheetPart v-if="byCategory" :title="t('legal.crossBorder.traded.byCategory')">
        <TradedLines v-if="categories.length > 0" class="categories" :lines="categories" />
        <NothingYet v-else :text="t('legal.crossBorder.traded.nothingSold')" />
      </SheetPart>
    </Sheet>
    <ExplainNotes :notes="explained" />
  </template>
</template>

<style scoped>
.sides { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: 0 var(--space-7); }
/* Two that stand beside each other begin on one line. */
.sides > .part { padding-block-start: var(--space-4); }
.categories { columns: 22rem auto; column-gap: var(--space-7); }
.categories :deep(li) { break-inside: avoid; }
</style>
