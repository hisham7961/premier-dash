<script setup>
/* The last finished day leads with its figures and their course; beside it what is critical now and what waits for this reader, and then the rest of the brief. */
import { computed } from 'vue';
import BriefBody from './BriefBody.vue';
import BriefHead from './BriefHead.vue';
import GraveEvents from './GraveEvents.vue';
import NothingYet from '../../legal/NothingYet.vue';
import Gripping from '../../layout/Gripping.vue';
import PageComing from '../../layout/PageComing.vue';
import ResourceState from '../../ResourceState.vue';
import Tile from '../../layout/Tile.vue';
import WaitingList from './WaitingList.vue';
import WriteBrief from './WriteBrief.vue';
import { figuresOf, gravestOf } from '../../../lib/strategy/office.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useBriefWork } from '../../../composables/useBriefWork.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const word = (key) => t(`strategy.office.${key}`);
const read = useStrategyResource((ask) => ask('/office/today'));
const today = computed(() => read.data.value?.data ?? null);
const work = useBriefWork(() => today.value.brief);
/** What the piece that leads tells whole, so that it is not told once more under it. */
const told = computed(() => (gravestOf(today.value.brief.sections) ? [] : figuresOf(today.value.brief.sections, (one) => sentenceOf(one, locale.value)).slice(0, 3).map(({ key }) => key)));
</script>

<template>
  <ResourceState :resource="read" :rows="8">
    <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :rows="[300, 240]" @retry="again" /></template>
    <div v-if="today" class="today">
      <!-- No brief yet: how it comes leads. What is critical and what waits stand under it only where there is something of it. -->
      <template v-if="!today.brief">
        <NothingYet shape="paper" :text="word('briefing.none')"><WriteBrief leads @written="read.load()" /></NothingYet>
        <GraveEvents v-if="today.grave.length > 0" :events="today.grave" :looked="today.looked" @done="read.load()" />
        <WaitingList v-if="today.waiting.rows?.length > 0 || today.waiting.count > 0" :waiting="today.waiting" />
      </template>
      <Gripping v-else form="step" :rows="[300, 200]">
        <template #lead="{ grips }">
          <BriefHead named :brief="today.brief" :work="work" :grips="grips" @done="read.load()" />
        </template>
        <!-- What was critical stands beside the brief. A day without it has what waits there, and says under it when it was last looked for. -->
        <template #beside="{ grips }">
          <GraveEvents v-if="today.grave.length > 0" :events="today.grave" :looked="today.looked" :grips="grips" @done="read.load()" />
          <WaitingList v-else :waiting="today.waiting" :grips="grips" />
        </template>
        <GraveEvents v-if="today.grave.length === 0" class="today__quiet" :events="[]" :looked="today.looked" />
      </Gripping>
      <WaitingList v-if="!today.brief || today.grave.length > 0" class="today__waits" :waiting="today.waiting" />
      <BriefBody v-if="today.brief" :brief="today.brief" :work="work" :told="told" />
    </div>
  </ResourceState>
</template>

<style scoped>
.today { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.today > :nth-child(n) { grid-column: 1 / -1; }
/* That nothing was critical is as high as its words, and what waits has the rest. */
.today > :deep(.is-gripping:has(.today__quiet)) { grid-template-rows: minmax(0, 1fr) auto; }
/* Over the whole row the first matter and those after it stand beside each other. */
@media (min-width: 1100px) { .today__waits :deep(.needs) { flex-direction: row; } .today__waits :deep(.needs > *) { flex: 1 1 0; } }
</style>
