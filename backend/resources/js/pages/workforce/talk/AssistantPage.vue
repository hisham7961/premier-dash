<script setup>
/*
 * The assistant of whoever reads: the talk with it, what waits for them, and what it may see and use of what they hold.
 * Nothing is allowed until it is ticked, and it approves nothing and speaks for nobody.
 */
import { computed } from 'vue';
import AssistantTalk from '../../../components/workforce/talk/AssistantTalk.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WaitsForMe from '../../../components/workforce/talk/WaitsForMe.vue';
import WhatItMaySee from '../../../components/workforce/talk/WhatItMaySee.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { saidIn } from '../../../lib/bilingual.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key) => t(`workforce.talk.assistant.${key}`);
const office = useWorkforceApi();
const read = useWorkforceResource((ask) => ask('/assistant'));
const mine = computed(() => read.data.value?.data ?? null);

const asks = useAct();
const ask = () => asks.run(async () => { await office.post('/assistant'); await read.load(); });
async function allow(permissions) {
    await office.put('/assistant', { permissions });
    useUiStore().toast(word('saved'), 'success');
    await read.load();
}

const WAITS = [['asks_you', '/workforce/work'], ['to_review', '/workforce/quality/reviews'], ['yours', '/workforce/work'], ['stands_still', '/workforce/work']];
const waits = computed(() => [
    ...WAITS.map(([key, to]) => ({ key, to, n: mine.value.waits[key] })),
    { key: 'messages', to: '/workforce/messages?box=unread', n: mine.value.messages.unread }, { key: 'meetings', to: '/workforce/meetings', n: mine.value.meetings },
].filter(({ n }) => n > 0));
</script>

<template>
  <WorkforcePage :title="t('workforce.talk.pages.assistant')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :wide="8" :rows="[200, 180]" @retry="again" /></template>
      <StateBlock v-if="mine && mine.assistant === null" state="empty" shape="reading" :title="word('none')" :body="`${word('noneBody')} ${word('noneThen')}`" :retryable="false">
        <RefusalNote :reasons="asks.refusals.value" />
        <UiButton v-if="mine.may_ask_for_one" variant="primary" :loading="asks.busy.value" @click="ask">{{ word('ask') }}</UiButton>
      </StateBlock>
      <div v-else-if="mine" class="mine">
        <Gripping form="step" :wide="8" :rows="[waits.length > 0 ? 200 : 116, 160]" stacked>
          <template #lead="{ grips }"><AssistantTalk :assistant="mine.assistant" :is-ready="mine.context !== null" :speaks-freely="mine.speaks_freely" :grips="grips" /></template>
          <template #beside="{ grips }"><WaitsForMe :waits="waits" :grips="grips" /></template>
          <Tile :title="word('limits')"><ul class="mine__limits"><li v-for="one in mine.limits" :key="one.en">{{ saidIn(one, locale) }}</li></ul></Tile>
        </Gripping>
        <WhatItMaySee :offered="mine.offered" :allowed-at="mine.allowed_at" :send="allow" />
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.mine { display: flex; flex-direction: column; gap: var(--space-3); }
.mine > * { min-width: 0; }
.mine__limits { display: grid; flex: 1 1 auto; margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.mine__limits li { display: grid; align-content: center; min-block-size: 44px; }
.mine__limits li + li { border-block-start: 1px solid var(--line); }
</style>
