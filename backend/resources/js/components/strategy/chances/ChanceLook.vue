<script setup>
/*
 * When the center looked for opportunities last, and what it asked. Only a question that was answered may say
 * that nothing was found; one that could not be asked says why instead.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { ANSWER_TONES, labelOf } from '../../../lib/strategy/chances.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({ look: { type: Object, default: null }, mayAsk: { type: Boolean, default: false } });
const emit = defineEmits(['asked']);
const { t, tn, locale } = useI18n();
const center = useStrategyApi();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.chances.look.${key}`, values);

/** What could not be answered stands first: it is what a reader has to know of a short list. */
const LAST = ['found', 'nothing', 'does_not_apply'];
const questions = computed(() => [...(props.look?.questions ?? [])].sort((one, other) => LAST.indexOf(one.answer.value) - LAST.indexOf(other.answer.value)));
const open = computed(() => questions.value.filter(({ answer }) => !LAST.includes(answer.value)).length);
const rows = computed(() => questions.value.map(({ question, answer, why, came }) => ({
    key: question.value, name: labelOf(question, locale.value), state: labelOf(answer, locale.value), tone: ANSWER_TONES[answer.value],
    about: [sentenceOf(why, locale.value), came > 0 ? word('came', { n: formatNumber(came, { locale: locale.value }) }) : null],
})));
const says = computed(() => {
    if (!props.look) return word('never');
    if (props.look.state.value === 'running') return word('running');

    return word('last', { when: formatDateTime(props.look.done_at ?? props.look.started_at, locale.value) });
});

async function lookNow() {
    if (!await run(() => center.post('/opportunities/looks', {}))) return;
    useUiStore().toast(word('asked'), 'success');
    emit('asked');
}
</script>

<template>
  <section class="look">
    <div class="look__head">
      <p>{{ isolateFigures(says) }} <span v-if="open > 0" class="look__open">{{ isolateFigures(tn('strategy.chances.look.open', open)) }}</span></p>
      <UiButton v-if="mayAsk" size="sm" :loading="busy" @click="lookNow">{{ word('now') }}</UiButton>
    </div>
    <RefusalNote :reasons="refusals" />
    <FoldedPart v-if="rows.length > 0" :label="word('questions')"><RowList :rows="rows" /></FoldedPart>
  </section>
</template>

<style scoped>
.look { display: grid; gap: var(--space-1); }
.look__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.look__head p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.look__open { color: var(--warning-text); }
</style>
