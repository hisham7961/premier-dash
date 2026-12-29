<script setup>
/*
 * What a group came to in its latest report that has figures: the result with its days, and whose it is, on one band. Nothing is drawn for a
 * reader who may not see figures of a group, and nothing where no report was finished; the page then has its companies alone.
 *
 *     <GroupResult :group="7" @known="…" />
 */
import { computed, watch } from 'vue';
import FigureText from '../ui/FigureText.vue';
import PartsBand from '../records/PartsBand.vue';
import { consolidation as api } from '../../api/endpoints.js';
import { formatDateRange, formatFacts } from '../../lib/format.js';
import { formatDecimal } from '../../lib/money.js';
import { isAvailable } from '../../lib/metric.js';
import { said } from '../../lib/consolidation.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ group: { type: [Number, String], required: true } });
const emit = defineEmits(['known']);
const { t, locale } = useI18n();

const latest = useResource(async (signal) => {
    const { data: group } = await api.group(props.group, signal);
    const last = group.may?.see_figures ? group.reports?.find(({ state }) => state.code === 'completed') : null;

    return last ? api.report(props.group, last.id, signal) : { data: null };
}, { immediate: true });
const report = computed(() => latest.data.value?.data ?? null);
const result = computed(() => report.value?.totals?.find(({ what }) => what.code === 'net_profit') ?? null);
watch(result, (now) => emit('known', now !== null), { immediate: true });
const about = computed(() => formatFacts([said(report.value.kind, locale.value), report.value.is_complete ? null : t('consolidation.report.incomplete')], locale.value));
const say = (value) => formatDecimal(String(value), { compact: true, decimals: 1, locale: locale.value });
/** Whose it is, where both have a part in it that is above nothing: a band cannot hold less than nothing. */
const whose = computed(() => {
    const { group: ours, outside: theirs } = report.value?.owners?.result ?? {};
    if (![ours, theirs].every((one) => isAvailable(one) && Number(one.value) > 0)) return [];

    return [{ key: 'ours', name: t('consolidation.report.word.ours'), value: ours.value, hue: 'violet' }, { key: 'theirs', name: t('consolidation.report.word.theirs'), value: theirs.value, hue: 'orchid' }];
});
</script>

<template>
  <div v-if="result" class="came">
    <p class="came__what">{{ said(result.what, locale) }} <span>{{ formatDateRange(report.period.from, report.period.to, locale) }}</span></p>
    <p class="came__figure big"><FigureText :metric="result.all" /></p>
    <p class="came__about">{{ about }}</p>
    <PartsBand v-if="whose.length > 0" class="came__whose" :label="said(result.what, locale)" :items="whose" :say="say" />
  </div>
</template>

<style scoped>
.came { min-inline-size: 0; }
.came p { margin: 0; }
.came__what { font-size: var(--type-2); font-weight: var(--weight-word); }
.came__what span, .came__about { font-weight: var(--weight-text); color: var(--text-2); }
.came__figure { margin-block: var(--space-1); font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.came__about { font-size: var(--type-1); }
.came__whose { margin-block-start: var(--space-5); }
@media (max-width: 640px) { .came__figure { font-size: var(--type-5); } }
</style>
