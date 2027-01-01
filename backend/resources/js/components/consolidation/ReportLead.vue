<script setup>
/*
 * A report of a group in its first window: the way from what the companies sold to what is left for the owners of the group, what the
 * report lacks, and what is owned against what is owed.
 *
 * Where the amounts of the report do not make a way that adds up, or nothing was left, the same steps stand as a waterfall.
 */
import { computed, ref } from 'vue';
import Falls from '../current/Falls.vue';
import FigureText from '../ui/FigureText.vue';
import LeadArea from '../layout/LeadArea.vue';
import DotCount from '../layout/DotCount.vue';
import NeedsYou from '../layout/NeedsYou.vue';
import Ring from '../marks/Ring.vue';
import Sides from '../records/Sides.vue';
import Tile from '../layout/Tile.vue';
import UiIcon from '../UiIcon.vue';
import Waterfall from '../charts/Waterfall.vue';
import { sidesOfReport } from '../../lib/groupDrawing.js';
import { formatDateRange, formatNumber } from '../../lib/format.js';
import { isAvailable } from '../../lib/metric.js';
import { said } from '../../lib/consolidation.js';
import { useGroupFalls } from '../../composables/useGroupFalls.js';
import { useSettling } from '../../composables/useSettling.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    report: { type: Object, required: true },
    /** What makes it incomplete. */
    lacking: { type: Array, default: () => [] },
});
defineEmits(['lacks']);

const { t, tn, locale } = useI18n();
const { eachOnce, pagesOf } = useSettling();
const word = (key) => t(`consolidation.report.${key}`);
const number = (n) => formatNumber(n, { locale: locale.value });
const { falls, words, say, share } = useGroupFalls(computed(() => props.report));
const totalOf = (what) => props.report.totals?.find((total) => total.what.code === what);
const metricOf = (what) => totalOf(what)?.all ?? null;

const near = ref(null);
const sides = computed(() => sidesOfReport(props.report, { words: words.value, locale: locale.value }));

/** The same way step by step, for a report that ends in a loss or lacks one of its amounts. */
const steps = computed(() => {
    const [income, gross, result] = ['income', 'gross_profit', 'result'].map(metricOf);
    if (falls.value || !isAvailable(income) || !isAvailable(result)) return [];
    const costs = props.report.lines.filter(({ section }) => section.code === 'cost_of_sales');
    const step = (key, name, metric, sign) => ({ key, name, value: metric?.value ?? null, sign });
    const spent = metricOf('expenses');

    return [
        step('income', words.value.group, income, 0),
        ...(isAvailable(gross) && costs.length > 0 ? [...costs.map((line) => step(`c${line.id}`, locale.value === 'ar' ? line.label_ar : line.label, line.amount, -1)), step('gross', words.value.gross, gross, 0)] : []),
        ...(isAvailable(spent) ? [step('expenses', said(totalOf('expenses').what, locale.value), spent, -1)] : []),
        step('result', words.value.result, result, 0),
    ];
});

/** What of the result belongs to other owners stands in the way drawn beneath. Where it is not known it stands here, and why. */
const othersUnknown = computed(() => {
    const metric = props.report.owners?.result?.outside;

    return metric && !isAvailable(metric) ? [{ key: 'others', label: words.value.theirs, metric }] : [];
});
const facts = computed(() => ['income', 'gross_profit', props.report.is_complete ? 'expenses' : 'net_worth'].map(totalOf).filter(Boolean).map((total) => ({ key: total.what.code, label: said(total.what, locale.value), metric: total.all })).concat(othersUnknown.value));

const things = computed(() => eachOnce(props.lacking).length);
const pages = computed(() => pagesOf(props.lacking));
const waits = computed(() => (props.report.is_complete ? [] : [{
    key: 'lacks', kind: word('incomplete'), icon: 'alert',
    ...(things.value > 0
        ? { figure: { metric: { state: 'ok', value: String(things.value) }, kind: 'count' }, title: tn('consolidation.report.lacksCount', things.value) }
        : { title: word('incompleteBody') }),
}]));
/** Whose the net worth is, as a ring, where both parts are known and neither is under nought. */
const shared = computed(() => {
    const { group, outside } = props.report.owners?.net_worth ?? {};
    if (!isAvailable(group) || !isAvailable(outside) || !(Number(group.value) > 0) || Number(outside.value) < 0) return null;

    return [{ key: 'ours', name: words.value.ours, value: group.value, hue: 'sky' }, { key: 'theirs', name: words.value.theirs, value: outside.value, hue: 'orchid' }];
});
const ofOurs = computed(() => (Number(shared.value[0].value) / (Number(shared.value[0].value) + Number(shared.value[1].value))) * 100);
</script>

<template>
  <LeadArea
    form="bay" :label="word('result')" :period="formatDateRange(report.period.from, report.period.to, locale)" :metric="metricOf('result')"
    :finding="word(`is.${report.kind.code}`)" :facts="facts" :rows="[500, 226]" :reach="64"
  >
    <Falls v-if="falls" v-model:near="near" v-bind="falls" :label="word('falls')" :height="336" :most="150" :start="128" />
    <Waterfall v-else-if="steps.length > 0" bare :steps="steps" :currency="report.currency" :label="word('falls')" :height="300" />

    <template #beside="{ grips }">
      <NeedsYou v-if="!report.is_complete" :title="word('lacks')" :items="waits" :nothing="word('whole')" :grips="grips">
        <template #first>
          <DotCount v-if="things > 0" class="settled__dots" :count="things" :lines="4" />
          <ul v-if="pages.length > 0" class="settled">
            <li v-for="page in pages" :key="page.key">
              <component :is="page.to ? 'router-link' : 'span'" v-bind="page.to ? { to: page.to } : {}" class="settled__way"><span>{{ page.label }}</span><b class="num">{{ number(page.count) }}</b></component>
            </li>
          </ul>
        </template>
        <template #acts><button v-if="things > 0" type="button" class="settled__all" @click="$emit('lacks')">{{ word('seeLacks') }}</button></template>
      </NeedsYou>
      <Tile v-else hue="azure" :wide="12" :title="words.worth" :grips="grips">
        <p class="worth big"><FigureText :metric="metricOf('net_worth')" reason /></p>
        <Ring v-if="shared" class="worth__ring" :parts="shared" :label="words.worth" :size="196" :thick="34"><b class="num">{{ share(ofOurs) }}</b><span class="worth__of">{{ words.ours }}</span></Ring>
        <template #foot><p class="worth__said"><UiIcon name="done" :size="18" />{{ word('whole') }}</p></template>
      </Tile>
    </template>

    <template v-if="sides" #others>
      <Tile :title="word('owns')" :period="report.currency" :wide="12"><Sides class="sides-of" :label="word('owns')" :sides="sides" :say="say" /></Tile>
    </template>
  </LeadArea>
</template>

<style scoped>
.settled__dots { margin-block: auto; padding-block: var(--space-2); }
.settled { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.settled__way { display: flex; align-items: center; justify-content: space-between; gap: var(--space-4); min-block-size: 40px; padding-inline: var(--space-4) var(--space-3); border-radius: var(--corner-pill); background: var(--control); color: inherit; font-weight: var(--weight-word); text-decoration: none; }
a.settled__way:hover { text-decoration: underline; text-underline-offset: 4px; }
.settled__way b { font-size: var(--type-3); font-weight: var(--weight-lead); }
.settled__all { min-block-size: 44px; padding-inline: var(--space-5); border: 0; border-radius: var(--corner-pill); background: var(--on); color: var(--off); font: inherit; font-size: var(--type-1); font-weight: var(--weight-word); cursor: pointer; }
.worth { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); }
.worth__ring { align-self: center; margin-block: var(--space-4) auto; }
.worth__ring .worth__of { color: inherit; }
.worth__said { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); }
.sides-of { margin-block-start: auto; }
</style>
