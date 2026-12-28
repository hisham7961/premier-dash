<script setup>
/*
 * The control tower of one company: what waits for this reader beside the sales of these days, and the four questions the
 * center answers as four wide panels. In each what presses first leads with its figure and the others are lines beside it;
 * one that is well is quiet. What nothing is known of is named under its question and never drawn as calm.
 */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import BriefLines from './BriefLines.vue';
import CenterRegion from '../CenterRegion.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableName from '../../OpenableName.vue';
import ResourceState from '../../ResourceState.vue';
import TowerCard from '../TowerCard.vue';
import UiButton from '../../UiButton.vue';
import WaitingList from './WaitingList.vue';
import { cardsOf } from '../../../lib/strategy/office.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { provideUsual } from '../../../composables/useUsual.js';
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
        unknown: unknown.map((card) => ({ key: card.key, name: sentenceOf(card.title, locale.value), to: card.link, says: sentenceOf(card.said, locale.value) })),
    };
}));
/** The day the tower is of is said under it, and another only by whatever is older. */
provideUsual(() => (tower.value?.questions ?? []).flatMap(({ cards }) => cards.map((card) => ({ as_of: card.as_of }))), () => tower.value?.days.to ?? null);
const about = computed(() => word('madeAt', { at: formatDateTime(tower.value.made_at, locale.value), days: daysOf({ start: tower.value.days.from, end: tower.value.days.to }, locale.value) }));
</script>

<template>
  <ResourceState :resource="read" :rows="8">
    <div v-if="tower" class="tower-page">
      <AlertBanner v-if="tower.parts_failed > 0" tone="warning" :body="tn('strategy.office.tower.failed', tower.parts_failed)" />

      <div class="first">
        <WaitingList :waiting="tower.waiting" />
        <CenterRegion :title="word('linesTitle')" :subtitle="tower.lines_are_of ? word('linesOf', { day: formatDate(tower.lines_are_of, locale) }) : null" :is-empty="() => tower.lines.length === 0" :empty="word('noLines')">
          <BriefLines :lines="tower.lines" :height="340" />
        </CenterRegion>
      </div>

      <div class="questions">
        <CenterRegion v-for="one in questions" :key="one.key" :title="one.name">
          <NothingYet v-if="one.known.length + one.unknown.length === 0" :text="word('nothing')" />
          <div v-if="one.known.length > 0" class="matters"><div>
            <TowerCard :card="one.known[0]" first />
            <div v-if="one.known.length > 1" class="matters__next"><TowerCard v-for="card in one.known.slice(1)" :key="card.key" :card="card" /></div>
          </div></div>
          <section v-if="one.unknown.length > 0" class="unknown">
            <h3>{{ word('unknown') }}</h3>
            <ul>
              <li v-for="card in one.unknown" :key="card.key"><OpenableName :to="card.to">{{ card.name }}</OpenableName><span v-if="card.says">{{ isolateFigures(card.says) }}</span></li>
            </ul>
          </section>
        </CenterRegion>
      </div>

      <div class="made">
        <p>{{ isolateFigures(about) }}</p>
        <UiButton size="sm" variant="ghost" :loading="read.isLoading.value" @click="workOutAgain">{{ word('again') }}</UiButton>
      </div>
    </div>
  </ResourceState>
</template>

<style scoped>
.tower-page, .first, .questions { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.first { align-items: stretch; }
.matters { container-type: inline-size; }
.matters > div, .matters__next { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5) var(--space-6); }
/* What leads keeps a column of its own, and the lines beside it run down the two others. */
@container (min-width: 52rem) {
    .matters > div { grid-template-columns: minmax(0, 5fr) minmax(0, 12fr); align-items: start; }
    .matters__next { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
}
.unknown h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-3); }
.unknown ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.unknown li { display: grid; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.unknown li > :first-child { justify-self: start; font-size: var(--type-2); color: var(--text-2); }
.matters + .unknown { margin-block-start: var(--space-6); }
.made { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); padding-inline: var(--space-2); }
.made p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.made > :last-child { margin-inline-start: auto; }
@media (min-width: 1100px) {
    .first { grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); }
}
</style>
