<script setup>
/* The last finished day: what is critical now, beside it what the day came to and what waits for this reader, and then the brief itself. */
import { computed } from 'vue';
import BriefBody from './BriefBody.vue';
import BriefHead from './BriefHead.vue';
import GraveEvents from './GraveEvents.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import WaitingList from './WaitingList.vue';
import WriteBrief from './WriteBrief.vue';
import { briefAt } from '../../../lib/strategy/office.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useBriefWork } from '../../../composables/useBriefWork.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const word = (key) => t(`strategy.office.${key}`);
const read = useStrategyResource((ask) => ask('/office/today'));
const today = computed(() => read.data.value?.data ?? null);
const work = useBriefWork(() => today.value.brief);
</script>

<template>
  <ResourceState :resource="read" :rows="8">
    <div v-if="today" class="today">
      <!-- What is critical comes before the brief. That there is nothing stands beside it. -->
      <div class="today__top" :class="{ 'today__top--grave': today.grave.length > 0 }">
        <GraveEvents v-if="today.grave.length > 0" :events="today.grave" :looked="today.looked" @done="read.load()" />
        <div v-if="today.brief" class="today__brief">
          <div class="today__name">
            <h2>{{ sentenceOf(today.brief.title, locale) }}</h2>
            <OpenableLink :to="briefAt(today.brief.id)">{{ word('brief.toPage') }}</OpenableLink>
          </div>
          <BriefHead :brief="today.brief" :work="work" @done="read.load()" />
          <WaitingList :waiting="today.waiting" />
        </div>
        <NothingYet v-else :text="word('briefing.none')"><WriteBrief @written="read.load()" /></NothingYet>
        <GraveEvents v-if="today.grave.length === 0" :events="today.grave" :looked="today.looked" @done="read.load()" />
      </div>
      <BriefBody v-if="today.brief" :brief="today.brief" :work="work" />
      <WaitingList v-else :waiting="today.waiting" />
    </div>
  </ResourceState>
</template>

<style scoped>
.today { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.today__top, .today__brief { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-content: start; }
@media (min-width: 1100px) { .today__top { grid-template-columns: minmax(0, 5fr) minmax(0, 3fr); align-items: start; } .today__top--grave { grid-template-columns: minmax(0, 3fr) minmax(0, 5fr); } }
.today__name { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.today__name h2 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: 500; color: var(--text); }
.today__name a { font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
</style>
