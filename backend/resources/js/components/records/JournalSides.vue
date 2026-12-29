<script setup>
/*
 * The lines of an entry in the books, each on its own side: what is debited and what is credited stand beside each other, and every line has
 * a bar on one scale, so that it is seen what stands against what. A line of nought belongs to neither and is kept with the debits. Nothing
 * is added up here: the balance under them is the server's.
 *
 *     <JournalSides :lines="ledger.lines" :decimals="places" />
 */
import { computed } from 'vue';
import FigureText from '../ui/FigureText.vue';
import Share from './Share.vue';
import { inView } from '../../lib/share.js';
import { moneyDecimals } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    lines: { type: Array, required: true },
    /** For a line that does not say its own. */
    decimals: { type: Number, default: 3 },
    level: { type: Number, default: 4 },
});
const { t } = useI18n();
const isNought = (value) => value === null || value === undefined || Number(value) === 0;
const stands = computed(() => props.lines.flatMap((line, at) => ['debit', 'credit']
    .filter((side) => (side === 'debit' ? !isNought(line.debit) || isNought(line.credit) : !isNought(line.credit)))
    .map((side) => ({ key: `${side}:${line.id ?? at}`, side, line, value: line[side] }))));
const size = computed(() => inView(stands.value, ({ value }) => value, ({ line }) => line.company_currency));
const sides = computed(() => [['debit', 'azure'], ['credit', 'violet']].map(([key, hue]) => ({ key, hue, items: stands.value.filter(({ side }) => side === key) })).filter(({ items }) => items.length > 0));
</script>

<template>
  <div class="against">
    <section v-for="side in sides" :key="side.key" :class="`hue-${side.hue}`">
      <component :is="`h${level}`"><i aria-hidden="true" />{{ t(`ledger.${side.key}`) }}</component>
      <ul>
        <li v-for="{ key, line, value } in side.items" :key="key">
          <span class="against__name"><bdi>{{ line.label || line.entry || '\u2014' }}</bdi><small v-if="line.account_code"><span class="sr-only">{{ t('ledger.account') }}{{ ' ' }}</span><bdi>{{ line.account_code }}</bdi></small></span>
          <Share :of="size({ value, line })" :hue="side.hue"><FigureText :value="value" :currency="line.company_currency" :decimals="moneyDecimals(line.company_currency_decimals, decimals)" :show-currency="false" /></Share>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.against { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); gap: var(--space-5) var(--space-7); }
.against section { min-inline-size: 0; }
.against :is(h3, h4, h5) { display: flex; align-items: center; gap: var(--space-2); margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.against :is(h3, h4, h5) i { inline-size: 8px; block-size: 18px; border-radius: var(--corner-mark); background: linear-gradient(180deg, var(--hue-lit), var(--hue)); }
.against ul { margin: 0; padding: 0; list-style: none; }
.against li { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-4); padding-block: var(--space-2); }
.against li > :deep(.share) { flex: none; inline-size: 168px; text-align: var(--side-of-figures); }
.against__name { display: grid; min-inline-size: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.against__name small { margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: var(--weight-text); font-variant-numeric: tabular-nums; color: var(--text-3); }
@media (max-width: 640px) { .against li > :deep(.share) { inline-size: auto; } }
</style>
