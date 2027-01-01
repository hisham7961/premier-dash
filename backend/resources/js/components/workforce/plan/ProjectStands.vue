<script setup>
/*
 * Where a project stands: its state as the largest word, how many of its parts are done, what it waits for, what a yes would cost, what was decided, and what
 * its reader may do now. It is on lime where the next word is theirs.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import WhoLine from '../shared/WhoLine.vue';
import StateMark from '../shared/StateMark.vue';
import StepsDone from '../shared/StepsDone.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { FORWARD, HALTING, offeredFor } from '../../../composables/useProjectActs.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    project: { type: Object, required: true },
    /** What `useProjectActs` gave. */
    acts: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.${key}`, values);
const offered = computed(() => offeredFor(props.project.may));
/** Beside a plan that is carried out already, the yes is to the new version of it. */
const called = (act) => (act === 'accept' && props.project.plan ? word('acts.acceptNew', { n: props.project.proposed?.number }) : word(`acts.${act}`));
/** What stands on the piece in the hue of its matter where nobody here has a word to say. */
const HUES = { completed: 'teal', running: 'sky', stuck: 'coral' };
// What came of it may be said once more, but nothing waits for that.
const isOver = computed(() => ['refused', 'cancelled'].includes(props.project.state));
const isYours = computed(() => !isOver.value && (offered.value.some((act) => FORWARD.includes(act) && !(act === 'outcome' && props.project.outcome)) || (props.project.state === 'planning' && props.project.may.includes('change'))));
const look = computed(() => (isYours.value ? onSignal(true) : isOver.value ? {} : { hue: HUES[props.project.state] ?? 'graphite' }));
/** What a yes to the plan may cost is read at the button that gives it. */
const cost = computed(() => (['accept', 'ask_for_yes'].some((act) => offered.value.includes(act)) ? inLocale(props.project.proposed?.cost, 'text', locale.value) : null));
const lies = computed(() => props.project.lies_with);
const waits = computed(() => {
    const { state, may } = props.project;
    if (lies.value) return word(`project.${lies.value.kind === 'approval' ? 'liesApproval' : 'liesBoard'}`);
    // Whoever may give the word has the button for it, and is not told that somebody else is waited for.
    if ((state === 'proposed' && may.includes('accept')) || (state === 'planning' && may.includes('change'))) return null;

    return t(`workforce.chief.project.waits.${state}`, {}, '') || null;
});
/** What a person said at the end: the decision on the result, and what came of it. */
const said = computed(() => ['verdict', 'outcome'].filter((key) => props.project[key]).map((key) => {
    const one = props.project[key];

    return { key, label: word(`project.${key}`), text: inLocale(one, 'text', locale.value), note: one.note, by: word('project.by', { name: asWritten(inLocale(one.by, 'name', locale.value)), when: formatDateTime(one.at, locale.value) }) };
}));
</script>

<template>
  <Tile v-bind="look" :title="word('project.stands')" :grips="grips">
    <div class="now">
      <div class="now__state"><StateMark of="project" :state="project.state" :why="project.why" /></div>
      <SinceWhen :since="project.state_at" />
      <!-- Once a plan is drawn, whoever joins it stands at its end. -->
      <WhoLine v-if="!project.plan && !(project.proposed?.steps.length > 0)" :who="project.chief ?? null" :size="40" />
      <div v-if="project.steps" class="now__steps">
        <StepsDone :done="project.steps.done" :known="project.steps.all" />
        <span v-if="project.steps.without > 0">{{ isolateFigures(tn('workforce.chief.list.without', project.steps.without)) }}</span>
      </div>
      <p v-if="waits">{{ waits }}</p>
      <slot />
      <OpenableLink v-if="lies" class="now__link" :to="lies.to">{{ word(lies.kind === 'approval' ? 'project.toApproval' : 'project.toBoard') }}</OpenableLink>
      <p v-if="project.note" class="now__note"><bdi>{{ project.note }}</bdi></p>
      <div v-for="one in said" :key="one.key" class="now__said">
        <p><strong>{{ one.label }}</strong> {{ one.text }}</p>
        <p v-if="one.note"><bdi>{{ one.note }}</bdi></p>
        <p>{{ isolateFigures(one.by) }}</p>
      </div>
      <p v-if="cost"><strong>{{ word('terms.cost') }}</strong> {{ isolateFigures(cost) }}</p>
      <RefusalNote :reasons="acts.refusals.value" />
      <div v-if="offered.length > 0" class="now__acts" role="group" :aria-label="word('acts.label')">
        <UiButton
          v-for="act in offered" :key="act" :variant="FORWARD.includes(act) ? 'primary' : HALTING.includes(act) ? 'danger-quiet' : 'secondary'"
          :loading="acts.dialog.opening.value === act" :disabled="acts.busy.value" @click="acts.act(act)"
        >{{ isolateFigures(called(act)) }}</UiButton>
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.now { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); align-content: start; flex: 1 1 auto; font-size: var(--type-1); line-height: var(--leading-body); }
.now p { margin: 0; overflow-wrap: anywhere; }
.now strong { display: block; font-weight: var(--weight-name); }
.now__state { font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.now__state :deep(.chip) { white-space: normal; padding: 0; min-height: 0; border: 0; background: none; color: inherit; font: inherit; }
.now__state :deep(.state__why) { color: inherit; font-weight: var(--weight-text); }
.now__steps { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-4); }
.now__link { justify-self: start; display: inline-flex; align-items: center; min-height: 40px; color: inherit; font-weight: var(--weight-name); }
.now__note { font-size: var(--type-2); white-space: pre-line; }
.now__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
</style>
