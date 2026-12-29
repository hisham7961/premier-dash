<script setup>
/*
 * The kinds of sale of a period, under the rate that a rule puts on them: what no rule settles first, then the highest rate. A kind is one
 * line with its size among all of them, the largest first. What every kind of a rate has in common, its country or the relief it is under,
 * stands once beside the rate, and what every kind of the period has in common once at the foot.
 *
 *     <SalesByKind :kinds="[{ key, state, rate, tone?, stateLabel, attributes: [{ key, label, value, speaks }], remarks: [], base, lines }]" />
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { decimalsOf, formatPercent } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ kinds: { type: Array, required: true } });

const { t, locale } = useI18n();
const count = (n) => formatNumber(n, { locale: locale.value });
const percent = (rate) => formatPercent(rate, { locale: locale.value, decimals: decimalsOf(rate, 0) });

const size = ({ base }) => (isAvailable(base) ? Math.abs(Number(base.value)) : 0);
/** What each of some kinds says word for word. One kind alone keeps what it says. */
const shared = (kinds, saidBy) => (kinds.length < 2 ? [] : saidBy(kinds[0]).filter((said) => kinds.every((kind) => saidBy(kind).includes(said))));
const pairs = ({ attributes }) => attributes.map(({ label, value }) => `${label}: ${value}`);

const always = computed(() => shared(props.kinds, pairs));
const groups = computed(() => {
    const most = Math.max(...props.kinds.map(size)) || 1;
    const all = Map.groupBy(props.kinds, ({ state, rate }) => `${state} ${rate}`);

    return [...all].map(([key, kinds]) => {
        const said = [...always.value, ...shared(kinds, pairs)];
        const remarks = shared(kinds, (kind) => kind.remarks);

        return {
            key, rate: kinds[0].rate, state: kinds[0].state, tone: kinds[0].tone, stateLabel: kinds[0].stateLabel,
            says: [...said.filter((one) => !always.value.includes(one)), ...remarks],
            kinds: kinds.toSorted((a, b) => size(b) - size(a)).map((kind) => {
                const own = kind.attributes.filter(({ label, value }) => !said.includes(`${label}: ${value}`));

                // A kind that differs by nothing has the first of what is said of it for its name.
                return { ...kind, own: own.length > 0 ? own : kind.attributes.slice(0, 1), remarks: kind.remarks.filter((one) => !remarks.includes(one)), share: isAvailable(kind.base) ? (size(kind) / most) * 100 : null };
            }),
        };
    }).toSorted((a, b) => Number(a.state === 'decided' || a.state === 'relieved') - Number(b.state === 'decided' || b.state === 'relieved') || Number(b.rate ?? 0) - Number(a.rate ?? 0));
});
</script>

<template>
  <div class="kinds">
    <section v-for="group in groups" :key="group.key" class="rate" :class="{ 'rate--open': group.rate === null }">
      <header class="rate__head">
        <h4 v-if="group.rate !== null" class="rate__figure"><span class="sr-only">{{ t('legal.tax.rate') }}</span> <span class="num">{{ percent(group.rate) }}</span></h4>
        <StatusChip v-if="group.state !== 'decided'" :tone="group.tone" :label="group.stateLabel" />
        <p v-for="line in group.says" :key="line" class="rate__says">{{ isolateFigures(line) }}</p>
      </header>
      <ul class="rate__kinds">
        <li v-for="kind in group.kinds" :key="kind.key" class="kind">
          <p class="kind__name">
            <template v-if="kind.attributes.length === 0">{{ t('legal.tax.everySale') }}</template>
            <template v-for="(one, at) in kind.own" :key="one.key"><span :class="{ kind__also: at > 0 }"><span :class="one.speaks ? 'sr-only' : 'kind__label'">{{ one.label }}</span> <bdi>{{ one.value }}</bdi></span>{{ ' ' }}</template>
          </p>
          <span class="kind__bar" aria-hidden="true"><Stretch :look="kind.share === null ? 'unknown' : kind.rate === null ? 'open' : 'full'" :hue="kind.rate === null ? 'amber' : Number(kind.rate) === 0 ? 'chalk' : 'sky'" :round="5" :style="{ inlineSize: kind.share === null ? '64px' : `max(6px, ${kind.share}%)` }" /></span>
          <p class="kind__base"><span class="sr-only">{{ t('legal.tax.sales') }}</span> <FigureText :metric="kind.base" /></p>
          <p class="kind__lines"><span>{{ t('legal.tax.lines') }}</span> <span class="num">{{ count(kind.lines) }}</span></p>
          <p v-for="remark in kind.remarks" :key="remark" class="kind__remark">{{ isolateFigures(remark) }}</p>
        </li>
      </ul>
    </section>
    <p v-if="always.length > 0" class="always">{{ t('legal.tax.kindOfSale') }}. {{ always.join(' · ') }}</p>
  </div>
</template>

<style scoped>
.kinds { display: grid; gap: var(--space-6); padding: var(--space-2) var(--table-inset) var(--space-3); container-type: inline-size; }
.rate { display: grid; gap: var(--space-3); min-width: 0; }
.rate__head { display: flex; flex-wrap: wrap; align-items: center; align-content: start; gap: var(--space-2) var(--space-3); min-width: 0; }
.rate__figure { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.rate__says { flex: 1 1 100%; max-width: 46rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.rate__kinds { display: grid; gap: var(--space-3); min-width: 0; margin: 0; padding: 0; list-style: none; }
.kind { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-4); min-width: 0; font-size: var(--type-2); }
.kind p { margin: 0; }
.kind__name { font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.kind__also { margin-inline-start: var(--space-2); font-weight: var(--weight-text); color: var(--text-2); }
.kind__label { font-weight: var(--weight-text); color: var(--text-2); }
.kind__bar { grid-column: 1 / -1; block-size: 10px; }
.kind__bar .stretch { block-size: 100%; }
.kind__base { font-weight: var(--weight-figure); text-align: var(--side-of-figures); white-space: nowrap; }
.kind__lines { display: flex; gap: var(--space-1); font-size: var(--type-1); color: var(--text-3); }
.kind__remark { grid-column: 1 / -1; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.always { margin: 0; font-size: var(--type-1); color: var(--text-3); }
@container (max-width: 639px) { .kind__name, .kind__base { grid-row: 1; } .kind__lines { grid-row: 3; grid-column: 1 / -1; } }
@container (min-width: 640px) {
    .rate { grid-template-columns: 9rem minmax(0, 1fr); gap: var(--space-5); }
    .kind { grid-template-columns: minmax(8rem, 3fr) minmax(0, 4fr) 9rem 6rem; }
    .kind__bar { grid-column: auto; block-size: 16px; }
    .kind__lines { justify-content: flex-end; }
}
</style>
