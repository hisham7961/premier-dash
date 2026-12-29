<script setup>
/*
 * What research may take besides money and what it took: each limit as a scale of the month, with the day and one run in its line; what each
 * kind of work took; how the reading went; and each source, whether it may be paid and what it cost. What is reached stands coral.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FactGrid from '../../legal/FactGrid.vue';
import FigureText from '../../ui/FigureText.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import UseScales from '../look/UseScales.vue';
import WaysOut from '../WaysOut.vue';
import WorkTook from './WorkTook.vue';
import { amountIn } from '../../../lib/strategy/spend.js';
import { basisText } from '../../../lib/metric.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The answer of the page. */
    now: { type: Object, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.spend.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const amount = (unit, taken) => amountIn(unit, taken, t, locale.value);

const isTold = (expected) => expected.state !== 'unavailable';
const limits = computed(() => props.now.units.map(({ unit, month, day, run_most: run, expected }) => ({
    key: unit, name: word(`units.${unit}`), count: amount(unit, month.taken), used: month.taken, most: month.most, expected: isTold(expected) ? expected.value : null,
    says: [
        month.most === null ? null : word('limits.ofMost', { most: amount(unit, month.most), left: amount(unit, month.left) }),
        day.most === null ? null : word('limits.today', { taken: amount(unit, day.taken), most: amount(unit, day.most) }),
        run === null ? null : word('limits.oneRun', { most: amount(unit, run) }), isTold(expected) ? word('limits.due', { amount: amount(unit, expected.value) }) : null,
    ].filter(Boolean).join(' '),
})));
/** By which method the month is foretold, or why it is not yet, said once beneath all of them. */
const method = computed(() => props.now.units.filter(({ expected }) => isTold(expected)).map(({ expected }) => basisText(expected, t, locale.value)).find(Boolean) ?? props.now.units.filter(({ expected }) => !isTold(expected)).map(({ expected }) => inLocale(expected, 'detail', locale.value))[0]);
const told = computed(() => Object.entries(props.now.told).map(([key, value]) => ({ key, label: word(`told.${key}`), value: count(value) })));

function standing({ key, is_on: isOn, is_allowed: isAllowed, rests_seconds: rests }) {
    if (key === 'free') return ['positive', word('sources.free')];
    if (isOn === false) return ['neutral', word('sources.off')];
    if (rests) return ['danger', word('sources.rests', { minutes: Math.ceil(rests / 60) })];

    return isAllowed ? ['positive', word('sources.allowed')] : ['neutral', word('sources.notAllowed')];
}
const sources = computed(() => props.now.sources.map((one) => {
    const [tone, state] = standing(one);

    return {
        key: one.key, name: inLocale(one, 'name', locale.value), tone, state, cost: Number(one.cost?.value) > 0 ? one.cost : null,
        about: [[
            one.calls > 0 ? `${word('sources.calls')}: ${count(one.calls)}` : word('sources.notUsed'), one.last_used_on ? `${word('sources.last')}: ${formatDate(one.last_used_on, locale.value)}` : null,
            one.failures > 0 ? `${word('sources.failures')}: ${count(one.failures)}` : null,
        ].filter(Boolean).join(' · ')],
    };
}));
</script>

<template>
  <CenterRegion :title="word('limits.title')" :subtitle="word('limits.note')">
    <UseScales class="limits" :scales="limits" />
    <p v-if="method" class="note">{{ method }}</p>
  </CenterRegion>
  <CenterRegion :title="word('work.title')">
    <WorkTook v-if="now.by_module.length > 0" :works="now.by_module" />
    <NothingYet v-else :text="word('work.none')" />
    <div class="told"><h3>{{ word('told.title') }}</h3><FactGrid :facts="told" /></div>
  </CenterRegion>
  <CenterRegion :title="word('sources.title')" :subtitle="word('sources.note')">
    <RowList :rows="sources"><template #aside="{ row }"><b v-if="row.cost" class="cost"><FigureText :metric="row.cost" /></b></template></RowList>
    <WaysOut :ways="now.ways" />
  </CenterRegion>
</template>

<style scoped>
.limits { grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: var(--space-5) var(--space-6); margin: 0; }
/* The scales stand on one line, also where a name takes two. */
.limits > :deep(li) { grid-row: span 3; grid-template-rows: subgrid; row-gap: var(--space-2); }
.limits :deep(p) { align-items: last baseline; align-self: end; }
.note { margin: var(--space-4) 0 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.told { margin-block-start: var(--space-5); }
.told h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); }
.cost { font-size: var(--type-3); font-weight: var(--weight-figure); }
</style>
