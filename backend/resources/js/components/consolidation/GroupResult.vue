<script setup>
/*
 * What a group came to in its latest report that has figures: the result with its days, and whose it is, on one band. Nothing is drawn for a
 * reader who may not see figures of a group, and nothing where no report was finished; the page then has its companies alone.
 *
 *     <GroupResult :group="7" @known="…" />
 */
import { computed, watch } from 'vue';
import FigureText from '../ui/FigureText.vue';
import OpenableName from '../OpenableName.vue';
import PartsBand from '../records/PartsBand.vue';
import { consolidation as api } from '../../api/endpoints.js';
import { amidLine } from '../../lib/bilingual.js';
import { formatDateRange, formatFacts, formatNumber } from '../../lib/format.js';
import { formatDecimal } from '../../lib/money.js';
import { isAvailable } from '../../lib/metric.js';
import { said } from '../../lib/consolidation.js';
import { useComing } from '../../composables/useComing.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ group: { type: [Number, String], required: true } });
const emit = defineEmits(['known']);
const { t, locale } = useI18n();

const latest = useResource(async (signal) => {
    const { data: group } = await api.group(props.group, signal);
    const last = group.may?.see_figures ? group.reports?.find(({ state }) => state.code === 'completed') : null;

    return { waits: group.archived_at || !group.in_hand ? [] : waitsOf(group), data: last ? (await api.report(props.group, last.id, signal)).data : null };
}, { immediate: true });
const report = computed(() => latest.data.value?.data ?? null);
const waits = computed(() => latest.data.value?.waits ?? []);
/** What nobody has decided yet in this group, counted by the server, each a way to where it is decided. */
function waitsOf({ id, in_hand: hand, may }) {
    const at = (page) => `/finance/consolidation/${id}/${page}`;
    const n = (value) => formatNumber(value, { locale: locale.value });

    return [
        may.see_figures && hand.matches_to_check > 0 ? { key: 'matches', to: at('matches'), say: n(hand.matches_to_check) } : null,
        may.see_figures && hand.entries > 0 ? { key: 'entries', to: at('entries'), say: n(hand.entries) } : null,
        ...[['structures', 'structure'], ['policies', 'policy'], ['charts', 'chart']].filter(([, what]) => hand[what]).map(([key, what]) => ({ key, to: `${at(key)}/${hand[what].id}`, say: said(hand[what].status, locale.value) })),
    ].filter(Boolean);
}
const result = computed(() => report.value?.totals?.find(({ what }) => what.code === 'result') ?? null);
/** Its place is kept from the first moment, so that the companies beside it stand where they will stand. */
const isComing = useComing(latest);
watch([result, isComing], ([now, coming]) => emit('known', coming || now !== null), { immediate: true });
const about = computed(() => formatFacts([said(report.value.kind, locale.value), report.value.is_complete ? null : amidLine(t('consolidation.report.incomplete'))], locale.value));
const say = (value) => formatDecimal(String(value), { compact: true, decimals: 1, locale: locale.value });
/** Whose it is, where both have a part in it that is above nothing: a band cannot hold less than nothing. */
const whose = computed(() => {
    const { group: ours, outside: theirs } = report.value?.owners?.result ?? {};
    if (![ours, theirs].every((one) => isAvailable(one) && Number(one.value) > 0)) return [];

    return [{ key: 'ours', name: t('consolidation.report.word.ours'), value: ours.value, hue: 'violet' }, { key: 'theirs', name: t('consolidation.report.word.theirs'), value: theirs.value, hue: 'orchid' }];
});
</script>

<template>
  <div v-if="isComing" class="came came--coming" aria-hidden="true"><span class="skeleton" /><span class="skeleton" /><span class="skeleton" /></div>
  <div v-else-if="result || waits.length > 0" class="came">
    <template v-if="result">
    <p class="came__what">{{ said(result.what, locale) }} <span>{{ formatDateRange(report.period.from, report.period.to, locale) }}</span></p>
    <p class="came__figure big"><FigureText :metric="result.all" /></p>
    <p class="came__about">{{ about }}</p>
    <PartsBand v-if="whose.length > 0" class="came__whose" :label="said(result.what, locale)" :items="whose" :say="say" />
    </template>
    <!-- What waits is said where the group is chosen, so that nobody opens each to find the one that needs them. -->
    <ul v-if="waits.length > 0" class="came__waits" :aria-label="t('consolidation.overview.waiting')">
      <li v-for="one in waits" :key="one.key"><OpenableName :to="one.to">{{ t(`consolidation.tabs.${one.key}`) }} <b>{{ one.say }}</b></OpenableName></li>
    </ul>
  </div>
</template>

<style scoped>
.came { min-inline-size: 0; }
.came p { margin: 0; }
.came--coming { display: grid; align-content: start; gap: var(--space-3); min-block-size: 334px; }
.came--coming > * { block-size: 14px; inline-size: 38%; }
.came--coming > :nth-child(2) { block-size: 68px; inline-size: 62%; }
.came__what { font-size: var(--type-2); font-weight: var(--weight-word); }
.came__what span, .came__about { font-weight: var(--weight-text); color: var(--text-2); }
.came__figure { margin-block: var(--space-1); font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.came__about { font-size: var(--type-1); }
.came__waits { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-5) 0 0; padding: 0; list-style: none; }
.came__waits li { display: flex; align-items: center; min-block-size: 40px; padding-inline: var(--space-4); border-radius: var(--corner-pill); background: var(--control); font-size: var(--type-1); }
.came__waits b { margin-inline-start: var(--space-1); font-weight: var(--weight-lead); }
.came__whose { margin-block-start: var(--space-5); }
@media (max-width: 640px) { .came__figure { font-size: var(--type-5); } }
</style>
