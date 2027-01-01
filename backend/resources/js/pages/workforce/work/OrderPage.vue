<script setup>
/*
 * One piece of work, whoever has it: where it stands and why, what it waits for and what its reader may do, the
 * steps as they were done, what came of it, what it belongs with, and what was asked in the first place.
 *
 * It asks again only while something of it goes on by itself.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import AimPart from '../../../components/workforce/work/AimPart.vue';
import AroundPart from '../../../components/workforce/work/AroundPart.vue';
import CostOf from '../../../components/workforce/shared/CostOf.vue';
import EventLine from '../../../components/workforce/shared/EventLine.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import GiveWork from '../../../components/workforce/work/GiveWork.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import MessagesAbout from '../../../components/workforce/shared/MessagesAbout.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ResultRow from '../../../components/workforce/work/ResultRow.vue';
import RunSteps from '../../../components/workforce/work/RunSteps.vue';
import RunsBefore from '../../../components/workforce/work/RunsBefore.vue';
import SaidPart from '../../../components/workforce/work/SaidPart.vue';
import StandsNow from '../../../components/workforce/work/StandsNow.vue';
import StopDialog from '../../../components/workforce/shared/StopDialog.vue';
import WorkQuality from '../../../components/workforce/shared/WorkQuality.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { isolateFigures } from '../../../components/figureText.js';
import { isMoving } from '../../../lib/workforce/work.js';
import { useI18n } from '../../../i18n/index.js';
import { useOrderActs } from '../../../composables/useOrderActs.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn } = useI18n();
const word = (key, values) => t(`workforce.work.order.${key}`, values);
const id = Number(useRoute().params.order);

const record = useWorkforceResource(async (ask) => {
    const [order, runs, results] = await Promise.all([ask(`/orders/${id}`), ask(`/orders/${id}/runs`), ask('/results', { order: id, per_page: 50 })]);
    const last = runs.data[0] ? await ask(`/orders/${id}/runs/${runs.data[0].id}`) : null;

    return { order: order.data, runs: runs.data, asks: runs.meta?.asks ?? null, results: results.data, withheld: results.meta?.withheld ?? 0, run: last?.data ?? null };
});
const now = computed(() => record.data.value);
const order = computed(() => now.value?.order ?? null);
const run = computed(() => now.value?.run ?? null);
const former = computed(() => now.value?.runs.slice(1) ?? []);
const belongs = computed(() => order.value !== null && (order.value.parent !== null || ['children', 'needs', 'holds_up'].some((name) => order.value[name].length > 0)));
const title = computed(() => (order.value === null ? t('workforce.work.pages.order') : order.value.title ?? t('workforce.work.closedTitle')));
/** One word alone that stands beside the state already is not told a second time. */
const hasMoreSaid = computed(() => { const said = order.value?.said ?? []; return said.length > 1 || (said.length === 1 && said[0].said !== order.value.note); });
/** While nothing came of the work, how it was given stands with what was asked, unless a question stands in that place. */
const isGivenAbove = computed(() => !now.value?.results[0] && order.value.waits_for?.what !== 'answer');
/** A question takes the place of what came of it last: all that came of it then stands in the list. */
const asks = computed(() => order.value?.waits_for?.what === 'answer');
const listed = computed(() => (asks.value ? now.value?.results : now.value?.results.slice(1)) ?? []);
/** Nothing was done for it yet and nothing hangs on it: what happened is then read first, in the wide column. */
const isShort = computed(() => (run.value?.steps.length ?? 0) === 0 && !belongs.value && (now.value?.results.length ?? 0) === 0);

const acts = useOrderActs(order, () => record.load());
const { halting } = acts;
const isGiving = ref(false);
useWhileUnderWay(() => isMoving(order.value), () => record.again());
</script>

<template>
  <WorkforcePage :title="title">
    <RecordState :resource="record" :title="word('notThere')" :body="word('notThereBody')">
      <StandsNow :order="order" :run="run" :result="now.results[0] ?? null" :withheld="now.withheld" :asks="now.asks" :acts="acts" @part="isGiving = true" @answered="record.load()" />
      <div class="work">
        <div class="work__main">
          <p v-if="order.is_closed_to_you" class="work__note">{{ word('closed') }}</p>
          <p v-if="order.links.length > 0" class="work__note"><OpenableLink v-for="link in order.links.filter(({ to }) => to)" :key="link.to" :to="link.to">{{ word('elsewhere') }}</OpenableLink></p>

          <WorkforceRegion v-if="listed.length > 0 || (now.withheld > 0 && (asks || now.results.length > 0))" :title="word('results')" :withheld="now.withheld > 0">
            <LineRows><ResultRow v-for="one in listed" :key="one.id" :result="one" own /></LineRows>
          </WorkforceRegion>
          <WorkQuality v-if="now.results.length > 0 && !order.is_closed_to_you" :order="order.id" :called="title" @changed="record.load()" />
          <WorkforceRegion v-if="(run?.steps.length ?? 0) > 0" :title="word('steps')"><RunSteps :steps="run.steps" /></WorkforceRegion>
          <FoldedPart v-if="former.length > 0" :label="isolateFigures(tn('workforce.work.order.before', former.length))"><RunsBefore :runs="former" /></FoldedPart>
          <WorkforceRegion v-if="belongs" :title="word('around')"><AroundPart :order="order" /></WorkforceRegion>
          <WorkforceRegion v-if="hasMoreSaid" :title="word('said')"><SaidPart :said="order.said" /></WorkforceRegion>
          <WorkforceRegion v-if="isShort" :title="word('trail')" :is-empty="() => order.trail.length === 0"><EventLine :events="order.trail" :most="6" /></WorkforceRegion>
          <MessagesAbout v-if="!order.is_closed_to_you" :about="{ kind: 'order', id: order.id, name: title }" />
        </div>
        <div class="work__side">
          <WorkforceRegion v-if="!order.is_closed_to_you && !isGivenAbove" :title="word('stated')"><AimPart :order="order" :whole="asks" /></WorkforceRegion>
          <CostOf what="order" :id="order.id" />
          <WorkforceRegion v-if="!isShort" :title="word('trail')" :is-empty="() => order.trail.length === 0"><EventLine :events="order.trail" :most="6" /></WorkforceRegion>
        </div>
      </div>
      <StopDialog v-if="halting" kind="work" :name="title" :pause="halting === 'pause'" :send="acts.halt" @close="halting = null" @done="acts.halted" />
      <GiveWork v-if="isGiving" :about="{ parent: order.id }" :part-of="title" @close="isGiving = false" @done="record.load()" />
    </RecordState>
    <LegalDialog :dialog="acts.dialog" />
  </WorkforcePage>
</template>

<style scoped>
.work, .work__main, .work__side { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-content: start; }
.work__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.work__note a { display: inline-flex; align-items: center; min-height: 40px; color: var(--text); text-decoration-line: underline; font-weight: var(--weight-name); }
@media (min-width: 1100px) { .work { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); gap: var(--space-4); } }
</style>
