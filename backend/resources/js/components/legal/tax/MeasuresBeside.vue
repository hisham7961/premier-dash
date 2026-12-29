<script setup>
/*
 * What the books hold and what the rules come to, a measure at a time, all on one scale: the solid bar is recorded, the hatched one
 * worked out, and the difference stands at the end of the row, which is where the eye runs. A side nobody works out has no bar and
 * says so; one that is not known says why under the name of the measure.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import { isolateFigures } from '../../figureText.js';
import { isAvailable } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, name, about, reasons, recorded, restated, modelled, difference }`, as the server sends a measure. */
    rows: { type: Array, required: true },
    /** The currency of the law, where the books are kept in another. */
    restatedIn: { type: String, default: null },
});

const { t } = useI18n();
const word = (key, params) => t(`legal.taxWork.compare.${key}`, params);
const size = (metric) => (isAvailable(metric) ? Math.abs(Number(metric.value)) : 0);
/** Two currencies never share a scale: where the law has its own, the restated figure is what is measured. */
const recordedOf = (row) => (props.restatedIn ? row.restated : row.recorded);
const most = computed(() => Math.max(...props.rows.flatMap((row) => [size(recordedOf(row)), size(row.modelled)])) || 1);
const share = (metric) => `${(size(metric) / most.value) * 100}%`;
</script>

<template>
  <ul class="measures">
    <li v-for="row in rows" :key="row.key" class="measure" :class="{ 'measure--total': row.key === 'net' }">
      <div class="measure__says">
        <h3>{{ row.name }}</h3>
        <p>{{ isolateFigures(row.about) }}</p>
        <p v-for="why in row.reasons" :key="why" class="measure__why">{{ isolateFigures(why) }}</p>
      </div>
      <dl class="measure__sides">
        <div>
          <dt>{{ word('recorded') }}</dt>
          <dd><FigureText :metric="row.recorded" /><small v-if="row.restated"><FigureText :metric="row.restated" /></small></dd>
          <span v-if="size(recordedOf(row)) > 0" class="measure__bar" :style="{ '--share': share(recordedOf(row)) }" aria-hidden="true" />
        </div>
        <div>
          <dt>{{ word('modelled') }}</dt>
          <dd v-if="row.modelled"><FigureText :metric="row.modelled" /></dd><dd v-else class="measure__not">{{ word('notWorkedOut') }}</dd>
          <span v-if="size(row.modelled) > 0" class="measure__bar measure__bar--open" :style="{ '--share': share(row.modelled) }" aria-hidden="true" />
        </div>
      </dl>
      <p v-if="row.difference && isAvailable(row.difference)" class="measure__apart"><span>{{ word('difference') }}</span><b><FigureText :metric="row.difference" :signed="Number(row.difference.value) !== 0" /></b></p>
    </li>
  </ul>
</template>

<style scoped>
.measures { display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; container-type: inline-size; }
.measure { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 6fr) minmax(8rem, 3fr); gap: var(--space-3) var(--space-6); align-items: start; min-width: 0; }
.measure h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.measure--total h3 { font-size: var(--type-4); }
.measure__says p { margin: var(--space-1) 0 0; max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.measure__says .measure__why { color: var(--text-2); }
.measure__sides { display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-1); }
.measure__sides > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); align-items: baseline; }
.measure dt { color: var(--text-2); }
.measure dd { display: grid; justify-items: end; margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.measure small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.measure .measure__not { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.measure__bar { grid-column: 1 / -1; inline-size: max(6px, var(--share)); block-size: 14px; border-radius: 7px; background: var(--sky); }
.measure__bar--open { background: repeating-linear-gradient(135deg, var(--sky) 0 2.5px, transparent 2.5px 7px); box-shadow: inset 0 0 0 1.5px var(--sky); }
.measure__apart { display: grid; justify-items: end; margin: 0; font-size: var(--type-1); color: var(--text-2); }
.measure__apart b { font-size: var(--type-4); font-weight: var(--weight-figure); color: var(--text); }
@container (max-width: 820px) { .measure { grid-template-columns: minmax(0, 1fr); } .measure__apart { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; } }
</style>
