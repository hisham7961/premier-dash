<script setup>
/*
 * The control tower of one company: what waits for this reader, and the four questions the center answers, with
 * what presses first in each. What nothing is known of is named under its question and never drawn as calm.
 */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import BriefLines from './BriefLines.vue';
import CenterRegion from '../CenterRegion.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../../legal/RowList.vue';
import TowerCard from '../TowerCard.vue';
import UiButton from '../../UiButton.vue';
import WaitingList from './WaitingList.vue';
import { cardsOf } from '../../../lib/strategy/office.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ days: { type: Number, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.office.tower.${key}`, values);

/** It is kept for some minutes. Asked for once more by hand, it is worked out from what is there now. */
let anew = false;
const read = useStrategyResource((ask) => {
    const params = { days: props.days, ...(anew ? { again: 1 } : {}) };
    anew = false;

    return ask('/office/tower', params);
}, { also: () => props.days });
function workOutAgain() {
    anew = true;
    read.load();
}

const tower = computed(() => read.data.value?.data ?? null);
const questions = computed(() => tower.value.questions.map(({ key, name, cards }) => {
    const { known, unknown } = cardsOf(cards);

    return {
        key, name: sentenceOf(name, locale.value), known,
        unknown: unknown.map((card) => ({ key: card.key, name: sentenceOf(card.title, locale.value), to: card.link, about: [sentenceOf(card.said, locale.value)].filter(Boolean) })),
    };
}));
const about = computed(() => word('madeAt', { at: formatDateTime(tower.value.made_at, locale.value), days: daysOf({ start: tower.value.days.from, end: tower.value.days.to }, locale.value) }));
</script>

<template>
  <ResourceState :resource="read" :rows="8">
    <div v-if="tower" class="tower-page">
      <AlertBanner v-if="tower.parts_failed > 0" tone="warning" :body="tn('strategy.office.tower.failed', tower.parts_failed)" />

      <div class="first">
        <WaitingList :waiting="tower.waiting" />
        <CenterRegion :title="word('linesTitle')" :subtitle="tower.lines_are_of ? word('linesOf', { day: formatDate(tower.lines_are_of, locale) }) : null" :is-empty="() => tower.lines.length === 0" :empty="word('noLines')">
          <BriefLines :lines="tower.lines" />
        </CenterRegion>
      </div>

      <div class="made">
        <p>{{ isolateFigures(about) }}</p>
        <UiButton size="sm" variant="ghost" :loading="read.isLoading.value" @click="workOutAgain">{{ word('again') }}</UiButton>
      </div>
      <CenterRegion v-for="one in questions" :key="one.key" :title="one.name">
        <NothingYet v-if="one.known.length + one.unknown.length === 0" :text="word('nothing')" />
        <div v-if="one.known.length > 0" class="cards"><TowerCard v-for="card in one.known" :key="card.key" :card="card" /></div>
        <section v-if="one.unknown.length > 0" class="unknown">
          <h3>{{ word('unknown') }}</h3>
          <RowList :rows="one.unknown" />
        </section>
      </CenterRegion>
    </div>
  </ResourceState>
</template>

<style scoped>
.tower-page { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.made { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-end: calc(-1 * var(--space-4)); }
.made p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.first { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); align-items: start; gap: var(--space-5); }
.cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr)); gap: var(--space-3); }
.unknown h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text-muted); }
.cards + .unknown { margin-block-start: var(--space-4); }
</style>
