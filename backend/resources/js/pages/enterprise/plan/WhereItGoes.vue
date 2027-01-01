<script setup>
/*
 * Where an approved budget is going. How will the year end if it goes on like this? The figure it is seen to come to leads, and under it on one
 * scale what was planned, what happened so far and what is bound. Under that the periods, each against its line; what the difference is made of
 * beside the outlooks that were kept. What the budget itself says stands beside the lead (slot `beside`).
 */
import { computed } from 'vue';
import AmountBars from '../../../components/enterprise/plan/AmountBars.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NoteLine from '../../../components/ui/NoteLine.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PeriodColumns from '../../../components/enterprise/plan/PeriodColumns.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewBlock from '../../../components/enterprise/ViewBlock.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import WhyMissing from '../../../components/enterprise/WhyMissing.vue';
import { formatMonthOfYear } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { whyMissing } from '../../../lib/figureNotes.js';
import { isAvailable } from '../../../lib/metric.js';
import { today } from '../../../lib/legalRisk.js';
import { usePlanningWords } from '../../../lib/enterprise/planning.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { written } from '../../../lib/enterprise/figures.js';

const props = defineProps({ /** The version as its page read it. */ plan: { type: Object, required: true } });
const { t, tn, locale, word, say, span, titled } = usePlanningWords();
const api = useEnterpriseApi();
const at = computed(() => `/budgets/${props.plan.id}/outlooks`);
const answer = useEnterpriseResource((ask) => ask(at.value));
const told = computed(() => answer.data.value?.data);
const mayKeep = computed(() => answer.data.value?.meta?.may_keep === true);
const blocks = computed(() => Object.fromEntries((told.value?.blocks ?? []).map((one) => [one.key, one])));
/** What this page draws itself. Whatever else the server tells of it stands under it as it comes. */
const DRAWN = ['at_a_glance', 'course', 'periods'];
const others = computed(() => (told.value?.blocks ?? []).filter(({ key }) => !DRAWN.includes(key)));
const hue = computed(() => (props.plan.direction === 'earn' ? 'violet' : 'coral'));

const tiles = computed(() => blocks.value.at_a_glance?.tiles ?? []);
const tile = (key) => tiles.value.find((one) => one.key === key);
/** How the year is seen to end, or what happened so far where nobody can see further. */
const leads = computed(() => ['seen', 'actual'].map(tile).find((one) => isAvailable(one?.value)) ?? null);
const LOOKS = { planned: ['rest', 'chalk'], seen: ['open'], committed: ['full', 'amber'], free: ['full', 'teal'] };
const bars = computed(() => ['planned', 'actual', 'seen', ...tiles.value.map(({ key }) => key)].filter((key, n, all) => all.indexOf(key) === n).map(tile).filter(Boolean).filter(({ value }) => isAvailable(value)).map((one) => {
    const [look, own] = LOOKS[one.key] ?? ['full'];

    return { key: one.key, name: say(one.title), metric: one.value, look, hue: own ?? hue.value, isSaid: one.key === leads.value?.key };
}));
/** What nobody can tell is named under the figure, those of one state together. */
const untold = computed(() => Object.entries(Object.groupBy(tiles.value.filter(({ value }) => !isAvailable(value)), ({ value }) => saidOf(value))).map(([state, its]) => `${state}: ${inOneLine(its.map(({ title }) => say(title)), locale.value)}`));
/** Why one of them is missing, and what those that are estimated rest on. */
const notes = computed(() => tiles.value.map(({ title, value }) => ({ label: say(title), metric: value })));

const numberOf = (metric) => (isAvailable(metric) ? Number(metric.value) : null);
const saidOf = (metric) => written(metric, { t, tn, locale: locale.value });
const periods = computed(() => {
    const [seen, planned] = ['seen', 'planned'].map((key) => blocks.value.course?.lines.find((one) => one.key === key)?.values ?? []);

    return props.plan.periods.map(({ start, end }, n) => ({
        key: start, name: formatMonthOfYear(start, locale.value), whole: span([start, end].map((one) => one.slice(0, 7))),
        value: numberOf(seen[n]), look: seen[n]?.state === 'ok' ? 'full' : 'open', text: saidOf(seen[n]), line: numberOf(planned[n]), lineText: planned[n] ? saidOf(planned[n]) : null,
    }));
});
/** Why a period has no figure, each reason once with its periods, unless the figures over them say it. */
const periodsSay = computed(() => {
    const seen = blocks.value.course?.lines.find(({ key }) => key === 'seen')?.values ?? [];

    return whyMissing(periods.value.map(({ name }, n) => ({ label: name, metric: seen[n] })), { t, locale: locale.value }, tiles.value.map(({ value }) => value));
});
const names = computed(() => ({ full: word('happened'), open: say(blocks.value.course.lines.find(({ key }) => key === 'seen')?.title), unknown: periods.value.find(({ value }) => value === null)?.text, line: word('planned') }));
/** With a single period the bars over it say it already. */
const isDrawn = computed(() => Boolean(blocks.value.course) && periods.value.length > 1);
const now = computed(() => props.plan.periods.findLast(({ start }) => start <= today())?.start ?? null);

const dialog = useDialog(answer.load);
const keep = () => dialog.ask({
    title: word('keepTitle'), about: titled(props.plan), note: word('version', { n: props.plan.number }), action: word('keep'), body: word('keepMeans'), said: word('kept'), after: answer.load,
    fields: [
        ...told.value.open.map(({ start, end }) => ({ key: start, type: 'number', label: word('seenFor', { period: span([start, end].map((one) => one.slice(0, 7))) }) })),
        { key: 'why', type: 'long', label: word('why'), wide: true },
    ],
    send: ({ why, ...typed }) => api.post(at.value, { why: why || null, amounts: Object.entries(typed).filter(([, amount]) => amount !== '' && amount !== null && amount !== undefined).map(([start, amount]) => ({ start, amount: String(amount) })) }),
});
</script>

<template>
  <Gripping form="step" :wide="7" :rows="[420, 0]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="word('goes')" :wide="12" :grips="grips">
        <ResourceState :resource="answer">
          <template #coming="{ state, again }"><PageComing :state="state" form="lead" :rows="[300]" @retry="again" /></template>
          <template v-if="told">
            <div v-if="leads" class="ends"><p class="ends__figure"><ViewFigure :metric="leads.value" /></p><p class="ends__name">{{ say(leads.title) }}</p></div>
            <p v-for="one in untold" :key="one" class="untold">{{ one }}</p>
            <AmountBars v-if="bars.length > 0" class="bars" :amounts="bars" />
            <WhyMissing v-if="notes.length > 0" class="notes" :figures="notes" />
            <div class="foot"><NoteLine :notes="[word('goesMeans')]" /><UiButton v-if="mayKeep" variant="secondary" @click="keep">{{ word('keep') }}</UiButton></div>
          </template>
        </ResourceState>
      </Tile>
    </template>
    <template #beside="{ grips }"><slot name="beside" :grips="grips" :is-told="isAvailable(tile('planned')?.value)" /></template>
  </Gripping>
  <TileGrid v-if="isDrawn || others.length > 0" class="under">
    <Tile v-if="isDrawn" :title="word('byPeriod')" :wide="others.length > 0 ? 7 : 12">
      <PeriodColumns class="periods" :periods="periods" :names="names" :label="word('byPeriod')" :hue="hue" :now="now" />
      <NoteLine :notes="periodsSay" />
      <FoldedPart v-if="blocks.periods" :label="word('inATable')"><ViewBlock :block="blocks.periods" is-named quiet /></FoldedPart>
    </Tile>
    <ViewBlock v-for="(block, n) in others" :key="block.key" :block="block" :wide="isDrawn && n === 0 ? 5 : 12" />
  </TileGrid>
  <FoldedPart v-if="blocks.periods && !isDrawn" :label="word('byPeriod')"><ViewBlock :block="blocks.periods" is-named quiet /></FoldedPart>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.ends { margin-block-start: var(--space-3); }
.ends p { margin: 0; }
.ends__figure { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.ends .ends__name { margin-block-start: var(--space-1); font-size: var(--type-1); color: var(--text-2); }
.untold { margin: var(--space-2) 0 0; font-size: var(--type-2); overflow-wrap: anywhere; }
.bars { margin-block-start: var(--space-5); }
.notes { margin-block-start: var(--space-5); }
.foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); margin-block-start: auto; padding-block-start: var(--space-5); }
.periods { margin-block-start: var(--space-4); }
.under { margin-block-start: var(--space-4); }
/* Neither the columns nor the amounts have room beside each other here. */
@media (min-width: 720px) and (max-width: 1099px) { .under > * { grid-column: 1 / -1; } }
@media (max-width: 640px) { .ends__figure { font-size: var(--type-5); } }
</style>
