<script setup>
/* Each source research may ask: whether it may be paid, how often it was asked and what it cost this month. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FigureText from '../../ui/FigureText.vue';
import RowList from '../../legal/RowList.vue';
import WaysOut from '../WaysOut.vue';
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
        ].filter(Boolean).join('. ')],
    };
}));
</script>

<template>
  <CenterRegion :title="word('sources.title')" :subtitle="word('sources.note')">
    <RowList :rows="sources"><template #aside="{ row }"><b v-if="row.cost" class="cost"><FigureText :metric="row.cost" /></b></template></RowList>
    <WaysOut :ways="now.ways" />
  </CenterRegion>
</template>

<style scoped>
.cost { font-size: var(--type-3); font-weight: var(--weight-figure); }
</style>
