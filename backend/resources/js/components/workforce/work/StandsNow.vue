<script setup>
/*
 * Where one piece of work stands now and why, with its steps as a string of beads and what its reader may do with it. What grips into it is
 * the question it waits on, on lime and answered there, and else what came of it last.
 */
import { computed } from 'vue';
import AnswerForm from './AnswerForm.vue';
import Gripping from '../../layout/Gripping.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import ResultNow from './ResultNow.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import StateMark from '../shared/StateMark.vue';
import StepBeads from './StepBeads.vue';
import StepsDone from '../shared/StepsDone.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import WaysOut from '../shared/WaysOut.vue';
import WhoLine from '../shared/WhoLine.vue';
import WorkIsHeld from './WorkIsHeld.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { formatDateTime } from '../../../lib/format.js';
import { noteOf } from '../../../lib/workforce/work.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    order: { type: Object, required: true },
    /** The last attempt with its steps, or null. */
    run: { type: Object, default: null },
    /** The newest of its results, or null. */
    result: { type: Object, default: null },
    /** The fields its question asks for, or null where it is answered in words. */
    /** How many results of it are closed to this reader. */
    withheld: { type: Number, default: 0 },
    asks: { type: Object, default: null },
    /** What `useOrderActs` gave. */
    acts: { type: Object, required: true },
});
defineEmits(['part', 'answered']);
const isByHand = computed(() => props.order.who?.being === 'human');

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.${key}`, values);
const when = (at) => formatDateTime(at, locale.value);

/** What lets it go on first, then what changes it, then what halts it. */
const ORDER = ['go_on', 'start', 'finish', 'close', 'redirect', 'reassign', 'needs', 'add_part', 'reopen', 'pause', 'cancel'];
const FORWARD = ['go_on', 'start', 'finish'];
const offered = computed(() => ORDER.filter((act) => props.order.may.includes(act)));
const mayAnswer = computed(() => props.order.may.includes('answer'));

const waits = computed(() => {
    const it = props.order.waits_for;
    // The state above and its reason have said that it waits for other work, or for whoever looks at its result.
    if (!it || (it.what === 'work' && props.order.why) || (it.what === 'review' && props.order.why?.key === 'somebody_looks_at_it')) return null;
    if (it.what === 'moment') return it.at ? word('waits.moment', { when: when(it.at) }) : null;

    return t(`workforce.work.waits.${it.what}`, {}, '') || null;
});
const live = computed(() => {
    const { run } = props.order;
    if (!run) return null;
    if (run.state === 'left') return word('waits.late', { when: when(run.heard_at) });
    if (run.state === 'queued' && props.run?.not_before) return word('waits.notBefore', { when: when(props.run.not_before) });

    return null;
});
const isRunning = computed(() => ['running', 'stopping'].includes(props.order.run?.state));
const steps = computed(() => (isRunning.value ? { done: props.order.run.steps_done, known: props.order.run.steps_known } : { done: props.order.steps_done, known: props.order.steps_known }));
const isCounted = computed(() => isRunning.value || steps.value.known !== null);
</script>

<template>
  <Gripping form="step">
    <template #lead="{ grips }">
      <Tile rank="lead" class="now" :title="word('order.stands')" :grips="grips">
        <div class="now__in">
          <WhoLine :who="order.who ?? null" :size="60" />
          <div class="now__state"><StateMark of="order" :state="order.stage" /></div>
          <div class="now__says">
    <p v-if="order.why">{{ isolateFigures(saidIn({ en: order.why.text, ar: order.why.text_ar }, locale)) }}</p>
    <p class="now__since"><SinceWhen :since="order.since" /> <SinceWhen v-if="isRunning" :heard="order.run.heard_at" /></p>
    <p v-if="!isByHand && (run?.steps.length ?? 0) === 0" class="now__since">{{ word(run ? 'order.noStep' : 'order.stepsNone') }}</p>
    <StepsDone v-if="isCounted" :done="steps.done" :known="steps.known" />
    <p v-if="waits" class="now__waits">{{ isolateFigures(waits) }}<template v-if="order.waits_for.what === 'answer' && !mayAnswer">. {{ word('waits.another') }}</template></p>
    <WorkIsHeld v-if="order.hold" :hold="order.hold" />
    <WaysOut :ways="order.ways" />
    <p v-if="live" class="now__waits">{{ isolateFigures(live) }}</p>
    <p v-if="order.note && order.note !== order.waits_for?.asked" class="now__note" dir="auto">{{ noteOf(order, locale) }}</p>
    <OpenableLink v-if="order.decided_at && order.decided_at.to !== result?.to_review" class="now__link" :to="order.decided_at.to">{{ word(`waits.open.${order.decided_at.what}`) }}</OpenableLink>
    <RefusalNote :reasons="acts.refusals.value" />
          </div>
          <StepBeads v-if="(run?.steps.length ?? 0) > 1" class="now__steps" :steps="run.steps" />
      <div v-if="offered.length > 0" class="now__acts" role="group" :aria-label="word('acts.label')">
        <UiButton
          v-for="act in offered" :key="act" :variant="FORWARD.includes(acts.called(act)) ? 'primary' : act === 'cancel' ? 'danger-quiet' : 'secondary'"
          :loading="acts.dialog.opening.value === act" :disabled="acts.busy.value" @click="act === 'add_part' ? $emit('part') : acts.act(act)"
        >{{ word(`acts.${acts.called(act)}`) }}</UiButton>
      </div>
        </div>
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Tile v-if="order.waits_for?.what === 'answer'" class="now__asks" v-bind="onSignal(mayAnswer)" :title="t('workforce.parts.states.order.needs_answer')" :grips="grips">
        <AnswerForm :question="noteOf({ ...order, note: order.waits_for.asked }, locale)" :asks="asks" :may="mayAnswer" :acts="acts" @answered="$emit('answered')" />
      </Tile>
      <ResultNow v-else :order="order" :result="result" :withheld="withheld" :grips="grips" />
    </template>
  </Gripping>
</template>

<style scoped>
.now__in { display: grid; align-content: start; justify-items: start; gap: var(--space-4); }
.now__state { font-size: var(--type-6); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.now__state :deep(.chip) { padding: 0; min-height: 0; border: 0; background: none; font: inherit; white-space: normal; text-align: start; }
@media (max-width: 480px) { .now__state { font-size: var(--type-5); } }
.now__state :deep(.chip--positive) { color: inherit; }
.now__says { display: grid; gap: var(--space-2); justify-items: start; max-width: 68ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.now__says :deep(p) { margin: 0; }
.now__steps { inline-size: 100%; }
.now__waits { font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.now__since { color: var(--text-3); }
.now__note { padding: var(--space-3) var(--space-4) !important; white-space: pre-line; overflow-wrap: anywhere; color: var(--text); background: var(--up); border-radius: var(--corner-inner); }
.now__link { display: inline-flex; align-items: center; min-height: 40px; color: var(--text); font-weight: var(--weight-name); }
.now__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
