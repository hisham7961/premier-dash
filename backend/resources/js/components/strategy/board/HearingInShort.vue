<script setup>
/* What the last meeting came to, on the page of the decision: its recommendation or why there is none, how sure, and what each option may bring or cost. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import MoneyOfOptions from './MoneyOfOptions.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import { isolateFigures } from '../../figureText.js';
import { saidToTheReader, sessionAt } from '../../../lib/strategy/board.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ session: { type: Number, required: true } });
const { t } = useI18n();
const word = (key, values) => t(`strategy.board.answer.${key}`, values);
const read = useStrategyResource((ask) => ask(`/board-sessions/${props.session}`), { also: () => props.session });
const result = computed(() => read.data.value?.data.result ?? null);
</script>

<template>
  <CenterRegion :title="word('last')" :subtitle="word('lastNote')" :resource="read" :rows="3" :withheld="(answer) => answer.data.result_withheld">
    <template #default="{ answer }">
      <div v-if="result" class="short">
        <p class="short__says">{{ isolateFigures(result.recommended ? word('recommends', { what: `\u2068${result.recommended_name}\u2069` }) : word('noRecommendation')) }}</p>
        <SaidLines :said="result.why" />
        <ConfidenceNote :confidence="result.confidence" />
        <MoneyOfOptions :leads="result.recommended" :facts="answer.data.facts" :options="saidToTheReader(answer.data.version.options, t('strategy.board.leaveIt'))" />
        <p v-if="!answer.data.asks_the_same_still" class="short__old">{{ word('otherQuestion') }}</p>
      </div>
      <OpenableLink class="way" :to="sessionAt(session)">{{ word('open') }}</OpenableLink>
    </template>
  </CenterRegion>
</template>

<style scoped>
.short { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.short__says { margin: 0; font-size: var(--type-4); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.short__old { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--watch); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
