<script setup>
/*
 * What a meeting came to: the option that leads or why none can be recommended and how sure that is, over the options on one scale; beside it
 * the voices by the option they speak for, and what comes next. Where the options part, what would turn the order, their money and what
 * somebody made of it stand beneath.
 */
import { computed } from 'vue';
import BoardMarks from './BoardMarks.vue';
import BoardMatrix from './BoardMatrix.vue';
import BoardTurns from './BoardTurns.vue';
import BoardWords from './BoardWords.vue';
import BoardVoices from './BoardVoices.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import MoneyOfOptions from './MoneyOfOptions.vue';
import Gripping from '../../layout/Gripping.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OptionsScale from './OptionsScale.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { decisionAt, optionName } from '../../../lib/strategy/board.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ session: { type: Object, required: true }, mayPrepare: { type: Boolean, default: false } });
const emit = defineEmits(['done', 'open']);
const { t } = useI18n();
const word = (key, values) => t(`strategy.board.answer.${key}`, values);
const result = computed(() => props.session.result);
/** What makes it less sure stands with how sure it is, and not twice. */
const why = computed(() => { const unsure = new Set((result.value.confidence.because ?? []).map(({ text }) => text)); return result.value.why.filter(({ text }) => !unsure.has(text)); });
const hasMoney = computed(() => props.session.facts.some(({ key }) => /^(money|whatif)\./.test(key)));
/** Who leads in each case is called as the version calls it. */
const turns = computed(() => result.value.sensitivity.map((one) => ({ ...one, first_name: optionName(props.session.version, one.first) ?? one.first_name })));
/** What the last step before anything is done always is: a person. */
const next = computed(() => {
    const { state } = props.session.decision;
    if (!props.session.asks_the_same_still) return 'nextAskAgain';

    return state === 'under_review' ? (result.value?.recommended ? 'nextChoose' : 'nextSettle') : null;
});
</script>

<template>
  <template v-if="!result">
    <Tile rank="lead" :title="word('title')"><p class="answer__says">{{ word(session.result_withheld ? 'withheld' : 'none') }}</p><slot name="acts" /></Tile>
    <BoardMarks v-if="session.state === 'heard' && !session.result_withheld" :session="session" @done="emit('done')" />
  </template>
  <template v-else>
    <Gripping form="step" :rows="[300, 170]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="word('title')" :wide="7" :grips="grips">
          <div class="answer">
            <p v-if="result.recommended" class="answer__label">{{ word('recommended') }}</p>
            <p class="answer__says">{{ isolateFigures(result.recommended ? asWritten(result.recommended_name) : word('noRecommendation')) }}</p>
            <SaidLines :said="why" />
            <ConfidenceNote :confidence="result.confidence" />
          </div>
          <OptionsScale :result="result" />
        </Tile>
      </template>
      <template #beside="{ grips }"><BoardVoices short :session="session" :grips="grips" @read="emit('open', 'voices')" /></template>
      <Tile :rank="next && mayPrepare ? 'signal' : null" :hue="next && !mayPrepare ? 'amber' : null" :title="next ? word('next') : t('strategy.board.session.about')" :wide="5">
        <p v-if="next" class="answer__next">{{ word(next) }}</p>
        <slot v-else name="about" />
        <slot name="acts" />
        <div class="answer__ways">
          <button v-if="result.gaps.length > 0" type="button" class="way" @click="emit('open', 'open')">{{ word('toOpen') }}</button>
          <OpenableLink class="way" :to="decisionAt(session.decision_id)">{{ word('toDecision') }}</OpenableLink>
        </div>
      </Tile>
    </Gripping>
    <TileGrid>
      <Tile :title="t('strategy.board.matrix.title')" :wide="8" :tall="2"><p class="aside">{{ t('strategy.board.matrix.subtitle') }}</p><BoardMatrix :result="result" /></Tile>
      <Tile :title="t('strategy.board.turns.title')" :wide="4"><p class="aside">{{ t('strategy.board.turns.subtitle') }}</p><BoardTurns :turns="turns" /></Tile>
      <BoardMarks v-if="session.state === 'heard' && !session.result_withheld" :session="session" :wide="4" @done="emit('done')" />
      <Tile v-if="hasMoney" :title="t('strategy.board.money.title')" :wide="12"><p class="aside">{{ t('strategy.board.money.subtitle') }}</p><MoneyOfOptions whole :leads="result.recommended" :facts="session.facts" :options="session.version.options" /></Tile>
      <Tile :title="t('strategy.board.words.title')" :wide="12"><p class="aside">{{ t('strategy.board.words.subtitle') }}</p><BoardWords :session="session" :voice="null" @done="emit('done')" /></Tile>
      <Tile v-if="next" :title="t('strategy.board.session.about')" :wide="12"><slot name="about" /></Tile>
    </TileGrid>
  </template>
</template>

<style scoped>
.aside { margin: calc(-1 * var(--space-2)) 0 var(--space-3); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.answer { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); margin-block-end: var(--space-6); }
.answer__label { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--teal-hue); }
.answer__says { margin: 0; max-width: 28rem; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); color: var(--text); overflow-wrap: anywhere; text-wrap: balance; }
.answer__next { margin: 0 0 var(--space-3); max-width: 40rem; font-size: var(--type-2); line-height: var(--leading-body); }
.answer__ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
.way { display: inline-flex; align-items: center; min-height: 40px; padding: 0; font: inherit; font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; text-decoration: underline; text-underline-offset: 0.3em; background: none; border: 0; cursor: pointer; }
@media (max-width: 640px) { .answer__says { font-size: var(--type-4); } }
</style>
