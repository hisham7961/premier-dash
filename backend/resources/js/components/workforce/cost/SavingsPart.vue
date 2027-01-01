<script setup>
/* What was done without paying, and a model that measured as well for less. It proposes; nothing is changed here. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import DotCount from '../../layout/DotCount.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';
import { digitsFor, written } from '../../../lib/workforce/cost.js';

const props = defineProps({ savings: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const say = (key) => t(`workforce.cost.savings.${key}`);
const count = (value) => formatNumber(value, { locale: locale.value });
const again = computed(() => {
    const { charged, estimated, currency, of_uses: known, not_known: open } = props.savings.not_paid_again;
    const digits = digitsFor([charged, estimated]);
    const amount = (value) => written(value, currency, locale.value, digits);

    return [
        known > 0 ? t('workforce.cost.savings.saved', { charged: amount(charged), estimated: amount(estimated) }) : null,
        open > 0 ? tn('workforce.cost.savings.notKnown', open) : null,
    ].filter(Boolean);
});
const isNothing = computed(() => [props.savings.orders_done, props.savings.orders_without_a_model, props.savings.results_used_again].every((one) => one === 0));
const columns = computed(() => [{ key: 'work', label: say('work') }, { key: 'now', label: say('now') }, { key: 'proposed', label: say('proposed') }, { key: 'answers', label: say('answers'), numeric: true, align: 'end' }]);
const rows = computed(() => props.savings.cheaper_models.map((one, id) => ({ ...one, id })));
/** Both prices are told in the same digits, so that they can be compared. */
const price = (micros) => (micros / 1e6).toFixed(6);
const says = (model, digits) => [
    model.quality?.share == null ? null : `${say('quality')} ${formatPercent(model.quality.share, { locale: locale.value, decimals: 1 })}`,
    model.cost_micros == null ? null : `${say('price')} ${written(price(model.cost_micros), 'USD', locale.value, digits)}`,
    model.measured_on ? `${say('measured')} ${formatDate(model.measured_on, locale.value)}` : null,
].filter(Boolean);
</script>

<template>
  <Tile :title="say('title')" :hue="savings.orders_without_a_model > 0 ? 'teal' : null">
    <!-- A month in which nothing was finished says it once, and not as three noughts. -->
    <p v-if="isNothing" class="nothing">{{ say('nothing') }}</p>
    <template v-else>
      <p class="free"><b class="big">{{ count(savings.orders_without_a_model) }}</b> <span>{{ say('without') }}</span></p>
      <DotCount v-if="savings.orders_done > 0" :count="savings.orders_without_a_model" :of="savings.orders_done" :large="3" />
      <dl class="counts"><div><dt>{{ say('done') }}</dt><dd>{{ count(savings.orders_done) }}</dd></div><div><dt>{{ say('again') }}</dt><dd>{{ count(savings.results_used_again) }}</dd></div></dl>
    </template>
    <p v-for="line in again" :key="line" class="note">{{ line }}</p>
    <p v-if="rows.length === 0" class="note">{{ say('none') }}</p>
    <template v-else>
      <h3 class="head">{{ say('cheaper') }}</h3>
      <DataTable :columns="columns" :rows="rows">
        <template #cell-work="{ row }"><bdi>{{ inLocale(row.work, 'name', locale) }}</bdi></template>
        <template v-for="side in ['now', 'proposed']" :key="side" #[`cell-${side}`]="{ row }">
          <span class="model"><bdi>{{ inLocale(row[side], 'name', locale) }}</bdi><small v-for="line in says(row[side], digitsFor([row.now, row.proposed].filter((one) => one.cost_micros != null).map((one) => price(one.cost_micros))))" :key="line">{{ isolateFigures(line) }}</small></span>
        </template>
        <template #cell-answers="{ row }">{{ formatNumber(row.answers, { locale }) }}</template>
      </DataTable>
      <p class="note">{{ say('change') }}</p>
    </template>
  </Tile>
</template>

<style scoped>
.nothing { margin: 0 0 var(--space-3); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); text-wrap: balance; }
.free { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0 0 var(--space-3); font-size: var(--type-2); }
.free b { font-size: var(--type-6); font-weight: var(--weight-figure); }
.counts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: var(--space-4) 0 0; font-size: var(--type-1); }
.counts dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-figure); }
.head { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: inherit; }
.model small { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: inherit; }
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: inherit; }
</style>
