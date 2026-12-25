<script setup>
/* Where a project stands and why, how many of its parts are done, what it waits for, what was decided, and what its reader may do now. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import StateMark from '../shared/StateMark.vue';
import StepsDone from '../shared/StepsDone.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { FORWARD, HALTING, offeredFor } from '../../../composables/useProjectActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    project: { type: Object, required: true },
    /** What `useProjectActs` gave. */
    acts: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.${key}`, values);
const offered = computed(() => offeredFor(props.project.may));
/** Beside a plan that is carried out already, the yes is to the new version of it. */
const called = (act) => (act === 'accept' && props.project.plan ? word('acts.acceptNew', { n: props.project.proposed?.number }) : word(`acts.${act}`));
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
  <div class="now">
    <div class="now__head">
      <div class="now__state">
        <StateMark of="project" :state="project.state" :why="project.why" />
        <SinceWhen :since="project.state_at" />
      </div>
      <WhoLine :who="project.chief" :size="40" />
    </div>
    <div v-if="project.steps" class="now__steps">
      <StepsDone :done="project.steps.done" :known="project.steps.all" />
      <span v-if="project.steps.without > 0">{{ isolateFigures(tn('workforce.chief.list.without', project.steps.without)) }}</span>
    </div>
    <p v-if="waits">{{ waits }}</p>
    <OpenableLink v-if="lies" class="now__link" :to="lies.to">{{ word(lies.kind === 'approval' ? 'project.toApproval' : 'project.toBoard') }}</OpenableLink>
    <p v-if="project.note" class="now__note"><bdi>{{ project.note }}</bdi></p>
    <div v-for="one in said" :key="one.key" class="now__said">
      <p><strong>{{ one.label }}</strong> {{ one.text }}</p>
      <p v-if="one.note"><bdi>{{ one.note }}</bdi></p>
      <p class="now__by">{{ isolateFigures(one.by) }}</p>
    </div>
    <RefusalNote :reasons="acts.refusals.value" />
    <div v-if="offered.length > 0" class="now__acts" role="group" :aria-label="word('acts.label')">
      <UiButton
        v-for="act in offered" :key="act" :variant="FORWARD.includes(act) ? 'primary' : HALTING.includes(act) ? 'danger-quiet' : 'secondary'"
        :loading="acts.dialog.opening.value === act" :disabled="acts.busy.value" @click="acts.act(act)"
      >{{ isolateFigures(called(act)) }}</UiButton>
    </div>
  </div>
</template>

<style scoped>
.now { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; padding: 16px 18px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.now p { margin: 0; font-size: 14.5px; line-height: 1.7; color: var(--text); overflow-wrap: anywhere; }
.now__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px 24px; }
.now__state { display: grid; gap: 4px; min-width: 0; }
.now__steps { display: flex; flex-wrap: wrap; align-items: end; gap: 6px 16px; font-size: 13px; color: var(--text-muted); }
.now__link { justify-self: start; display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 600; }
.now .now__note { padding: 10px 12px; font-size: 14px; white-space: pre-line; background: var(--surface-sunken); border-radius: var(--radius-md); }
.now__said { padding-inline-start: 12px; border-inline-start: 3px solid var(--border-strong); }
.now .now__by { font-size: 13px; color: var(--text-muted); }
.now__acts { display: flex; flex-wrap: wrap; gap: 8px; padding-block-start: 12px; border-block-start: 1px solid var(--border); }
</style>
