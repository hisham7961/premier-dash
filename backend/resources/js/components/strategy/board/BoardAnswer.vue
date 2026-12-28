<script setup>
/*
 * What a meeting came to: the option that leads or why none can be recommended, how sure that is, the options
 * side by side, their money, and what would turn the order. What somebody made of it stands beneath.
 */
import { computed } from 'vue';
import BoardMarks from './BoardMarks.vue';
import BoardMatrix from './BoardMatrix.vue';
import BoardTurns from './BoardTurns.vue';
import BoardWords from './BoardWords.vue';
import CenterRegion from '../CenterRegion.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import MoneyOfOptions from './MoneyOfOptions.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { decisionAt } from '../../../lib/strategy/board.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ session: { type: Object, required: true } });
const emit = defineEmits(['done', 'open']);
const { t } = useI18n();
const word = (key, values) => t(`strategy.board.answer.${key}`, values);
const result = computed(() => props.session.result);
/** What makes it less sure stands with how sure it is, and not twice. */
const why = computed(() => { const unsure = new Set((result.value.confidence.because ?? []).map(({ text }) => text)); return result.value.why.filter(({ text }) => !unsure.has(text)); });
const hasMoney = computed(() => props.session.facts.some(({ key }) => /^(money|whatif)\./.test(key)));
/** What the last step before anything is done always is: a person. */
const next = computed(() => {
    const { state } = props.session.decision;
    if (!props.session.asks_the_same_still) return 'nextAskAgain';

    return state === 'under_review' ? (result.value?.recommended ? 'nextChoose' : 'nextSettle') : null;
});
</script>

<template>
  <CenterRegion :title="word('title')">
    <NothingYet v-if="!result" :text="word(session.result_withheld ? 'withheld' : 'none')" />
    <div v-else class="answer">
      <p class="answer__label">{{ word(result.recommended ? 'recommended' : 'notRecommended') }}</p>
      <p class="answer__says">{{ isolateFigures(result.recommended ? asWritten(result.recommended_name) : word('noRecommendation')) }}</p>
      <SaidLines :said="why" />
      <ConfidenceNote :confidence="result.confidence" />
      <SaidLines :said="session.agreement_note" />
      <p v-if="next" class="answer__next">{{ word(next) }}</p>
      <div class="answer__ways">
        <OpenableLink class="way" :to="decisionAt(session.decision_id)">{{ word('toDecision') }}</OpenableLink>
        <button v-if="result.gaps.length > 0" type="button" class="way" @click="emit('open')">{{ word('toOpen') }}</button>
      </div>
    </div>
  </CenterRegion>
  <template v-if="result">
    <CenterRegion :title="t('strategy.board.matrix.title')" :subtitle="t('strategy.board.matrix.subtitle')"><BoardMatrix :result="result" /></CenterRegion>
    <CenterRegion v-if="hasMoney" :title="t('strategy.board.money.title')" :subtitle="t('strategy.board.money.subtitle')"><MoneyOfOptions whole :leads="result.recommended" :facts="session.facts" :options="session.version.options" /></CenterRegion>
    <CenterRegion :title="t('strategy.board.turns.title')" :subtitle="t('strategy.board.turns.subtitle')"><BoardTurns :turns="result.sensitivity" /></CenterRegion>
    <div class="beside">
    <CenterRegion :title="t('strategy.board.words.title')" :subtitle="t('strategy.board.words.subtitle')"><BoardWords :session="session" :voice="null" @done="emit('done')" /></CenterRegion>
    <BoardMarks v-if="session.state === 'heard' && !session.result_withheld" :session="session" @done="emit('done')" />
    </div>
  </template>
</template>

<style scoped>
.beside { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr)); gap: var(--space-4); min-width: 0; }
.answer { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.answer__label { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-3); }
.answer__says { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.answer__next { margin: 0; max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-body); }
.answer__ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
.way { display: inline-flex; align-items: center; min-height: 40px; padding: 0; font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--text); background: none; border: 0; cursor: pointer; }
@media (max-width: 640px) { .answer__says { font-size: var(--type-4); } }
</style>
