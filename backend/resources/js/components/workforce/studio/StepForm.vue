<script setup>
/*
 * One step of an employee or of a template as a question: what is asked, what is still missing in it, its boxes, and
 * saving it. What the step means and what is missing is the server's; which boxes ask for it: `lib/workforce/studio.js`.
 *
 * What was typed stays while the record behind it is read again, so nothing is lost where somebody else saved first.
 */
import { computed, ref, watch } from 'vue';
import FormFields from '../../legal/FormFields.vue';
import LevelChoice from './LevelChoice.vue';
import LinesEditor from './LinesEditor.vue';
import LookChoice from '../shared/LookChoice.vue';
import OpenDepartment from './OpenDepartment.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import SkillsEditor from './SkillsEditor.vue';
import UiButton from '../../UiButton.vue';
import { fieldsOf, heldIn, saidIn, valuesOf } from '../../../lib/workforce/studio.js';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { stillNeeded } from '../../../lib/formFields.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useNeeded } from '../../../composables/useNeeded.js';

const props = defineProps({
    /** `{ key, terms, began_with, words, missing, thoughts }` as the server tells a step. */
    step: { type: Object, required: true },
    /** All terms there are, for a step that speaks of another one's. */
    terms: { type: Object, default: () => ({}) },
    choices: { type: Object, required: true },
    /** `{ departments, people, employees, skills }`. */
    office: { type: Object, required: true },
    action: { type: String, required: true },
    /** `({ terms, words, place }) => Promise`. */
    send: { type: Function, required: true },
    /** What another one saved meanwhile, in words, beside what stands in the boxes here. */
    theirs: { type: Array, default: () => [] },
    /** It may begin again as its role or template says. */
    mayReset: { type: Boolean, default: false },
});
const emit = defineEmits(['done', 'opened', /** What stands in the boxes now, before it is saved: who stands beside the form changes with it. */ 'saying']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.${key}`, values);
const { busy, refusals, run } = useAct();

const boxes = (said) => {
    const fields = fieldsOf(props.step.key, { word, locale: locale.value, choices: props.choices, office: props.office, held: { ...props.terms, ...said.terms } });
    const held = heldIn(props.step.key, said);

    return { held, values: valuesOf(props.step.key, fields, held) };
};
const begun = boxes(props.step);
const values = ref(begun.values);
let opened = JSON.stringify(begun.values);

const fields = computed(() => fieldsOf(props.step.key, { word, locale: locale.value, choices: props.choices, office: props.office, held: { ...props.terms, ...props.step.terms } }));
const { errors, ask } = useNeeded(() => fields.value, values);
const measures = computed(() => props.choices.measures.map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) })));
const isChanged = () => JSON.stringify(values.value) !== opened;
const canReset = computed(() => props.mayReset && Object.keys(props.step.began_with ?? {}).length > 0 && !['as_it_began', 'as_usual'].includes(props.step.state));

/** The boxes hold again what the role or the template says today. Nothing is sent until somebody saves. */
const reset = () => { values.value = boxes({ ...props.step, terms: props.step.began_with }).values; };

async function save() {
    const lacks = stillNeeded(fields.value, values.value, t('legal.frame.inEnglish'));
    ask();
    if (lacks.length > 0) {
        refusals.value = [t('legal.form.needed', { fields: formatList(lacks, locale.value) })];

        return;
    }
    if (await run(() => props.send(saidIn(props.step.key, fields.value, values.value, begun.held)))) {
        opened = JSON.stringify(values.value);
        emit('done');
    }
}

watch(values, () => emit('saying', saidIn(props.step.key, fields.value, values.value, begun.held)), { deep: true });

defineExpose({ isChanged });
</script>

<template>
  <form class="step" @submit.prevent="save">
    <p class="step__why">{{ word(`asks.${step.key}.why`) }}</p>
    <ul v-if="step.missing?.length > 0" class="step__missing">
      <li v-for="one in step.missing" :key="one.key">{{ inLocale(one, 'said', locale) }}</li>
    </ul>

    <template v-if="step.key === 'duties'">
      <LinesEditor v-model="values.duties" :legend="word('fields.duties')" :one="word('fields.duty')" :add="word('fields.addDuty')" />
      <LinesEditor v-model="values.goals" :legend="word('fields.goals')" :hint="word('fields.goalsHint')" :one="word('fields.goal')" :add="word('fields.addGoal')" :measures="measures" />
    </template>
    <LevelChoice v-if="step.key === 'level'" v-model="values.level" v-model:may-begin="values.may_begin" :legend="word('asks.level.ask')" :choices="choices" :has-schedule="(terms.schedules ?? []).length > 0" />
    <SkillsEditor v-if="step.key === 'skills'" v-model="values.skills" v-model:permissions="values.permissions" :library="office.skills" :choices="choices" />
    <FormFields v-if="fields.length > 0" v-model="values" :fields="fields" :errors="errors" />
    <LookChoice v-if="step.key === 'who'" v-model="values.look" :legend="word('fields.look')" />
    <OpenDepartment v-if="step.key === 'where'" :departments="choices.departments" @opened="(id) => { values.department_id = String(id); emit('opened'); }" />

    <ul v-if="step.thoughts?.length > 0" class="step__thoughts">
      <li v-for="one in step.thoughts" :key="one.key">{{ inLocale(one, 'said', locale) }}</li>
    </ul>
    <div v-if="theirs.length > 0" class="step__theirs" role="status">
      <p>{{ word('build.theirs') }}</p>
      <ul><li v-for="line in theirs" :key="line"><bdi>{{ line }}</bdi></li></ul>
      <p>{{ word('build.mineOver') }}</p>
    </div>
    <RefusalNote :reasons="refusals" />
    <slot name="before" />
    <div class="step__foot">
      <UiButton type="submit" variant="primary" :loading="busy">{{ action }}</UiButton>
      <slot name="aside" />
      <UiButton v-if="canReset" variant="ghost" @click="reset">{{ word('build.reset') }}</UiButton>
    </div>
  </form>
</template>

<style scoped>
.step { display: grid; gap: var(--space-4); min-width: 0; }
.step__why { margin: 0; max-width: 62ch; line-height: var(--leading-body); color: var(--text-2); }
.step__missing, .step__thoughts, .step__theirs ul { margin: 0; padding: 0; list-style: none; display: grid; gap: var(--space-1); line-height: var(--leading-body); }
.step__missing { padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--warning-tint); color: var(--warning-text); font-weight: var(--weight-name); }
.step__thoughts { font-size: var(--type-1); color: var(--text-2); }
.step__theirs { display: grid; gap: var(--space-2); padding: var(--space-3) var(--space-4); background: var(--up); border-radius: var(--corner-inner); }
.step__theirs p { margin: 0; font-weight: var(--weight-name); }
.step__foot { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
</style>
