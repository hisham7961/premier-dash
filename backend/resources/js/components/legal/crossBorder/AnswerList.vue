<script setup>
/*
 * What the rules made of each question that was put to them, a piece each: the question is its name, the answer stands large in it, and
 * what is to be watched has the colour of it. An answer is never green. A question nobody has put yet has no piece here.
 */
import { computed } from 'vue';
import AnswerBlock from './AnswerBlock.vue';
import Tile from '../../layout/Tile.vue';
import { answerTone } from '../../../lib/crossBorder.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The questions that can be asked of it, in order. */
    questions: { type: Array, required: true },
    answers: { type: Array, required: true },
    /** Of twelve columns: how wide each piece is, where others stand in its row. */
    wide: { type: Number, default: 6 },
});
const { t } = useI18n();

/** What a paper is wanted for, or a condition hangs on. */
const WANTS_A_LOOK = ['document_required', 'documentation_required', 'permitted_with_safeguards'];
const hueOf = (answer) => {
    if (answerTone(answer) === 'danger') return 'coral';
    if (answer.status === 'review_required' || WANTS_A_LOOK.includes(answer.outcome)) return 'amber';

    return answer.question === 'place_of_supply' && answer.status === 'determined' ? 'sky' : null;
};
const said = computed(() => props.questions.map((question) => props.answers.find((one) => one.question === question)).filter(Boolean));
</script>

<template>
  <Tile v-for="answer in said" :key="answer.question" :title="t(`legal.crossBorder.answer.question.${answer.question}`)" :wide="wide" :hue="hueOf(answer)">
    <AnswerBlock :question="answer.question" :answer="answer" bare unnamed />
  </Tile>
</template>
