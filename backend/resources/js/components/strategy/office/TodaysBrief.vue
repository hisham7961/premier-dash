<script setup>
/* The last finished day: what is critical now, the brief itself, and what waits for this reader. */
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
      <GraveEvents :events="today.grave" :looked="today.looked" @done="read.load()" />
      <template v-if="today.brief">
        <div class="today__name">
          <h2>{{ sentenceOf(today.brief.title, locale) }}</h2>
          <OpenableLink :to="briefAt(today.brief.id)">{{ word('brief.toPage') }}</OpenableLink>
        </div>
        <BriefHead :brief="today.brief" :work="work" @done="read.load()" />
        <BriefBody :brief="today.brief" :work="work" />
      </template>
      <NothingYet v-else :text="word('briefing.none')"><WriteBrief @written="read.load()" /></NothingYet>
      <WaitingList :waiting="today.waiting" />
    </div>
  </ResourceState>
</template>

<style scoped>
.today { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.today__name { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.today__name h2 { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.today__name a { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
