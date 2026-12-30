<script setup>
/*
 * An employee or a template from its name to who reviews its work, as one paper read from top to foot. Whatever is changed is changed
 * where it stands: its question opens in that place, and the parts before and after it stay in sight. Which one is open stands in the
 * address (`?step=skills`), so that a line of what is missing leads to its question and can be handed on.
 */
import { computed, nextTick, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import StepForm from './StepForm.vue';
import Story from '../../layout/Story.vue';
import StoryPart from '../../layout/StoryPart.vue';
import UiButton from '../../UiButton.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { toldIn } from '../../../lib/workforce/studio.js';
import { useI18n } from '../../../i18n/index.js';
import { useUnsaved } from '../../../composables/useUnsaved.js';

const props = defineProps({
    /** The steps in their order, as the server tells them. */
    steps: { type: Array, required: true },
    choices: { type: Object, required: true },
    office: { type: Object, required: true },
    /** The lists of its terms in words. */
    names: { type: Object, default: () => ({}) },
    /** Whether this reader may write in it now. */
    writes: { type: Boolean, default: false },
    /** `(said, step) => Promise`: saves a step. One that is refused because it was changed meanwhile fails after the record was read again. */
    send: { type: Function, required: true },
    mayReset: { type: Boolean, default: false },
});
const emit = defineEmits(['opened', /** What is being written now, or null once nothing is. */ 'saying']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.${key}`, values);
const route = useRoute();
const router = useRouter();
const form = ref(null);
const theirs = ref([]);

const at = computed(() => (props.writes ? props.steps.findIndex(({ key }) => key === route.query.step) : -1));
const step = computed(() => props.steps[at.value] ?? null);
const terms = computed(() => Object.assign({}, ...props.steps.map((one) => one.terms)));
const told = (one) => toldIn(one, { word, locale: locale.value, choices: props.choices, names: props.names, office: props.office });
const lacks = (one) => (one.missing?.length ?? 0) > 0;
/** What was written here stands in colour; what is as its role says, or as for anybody new, rests. */
const rests = (one) => ['as_it_began', 'as_usual'].includes(one.state);
const stands = (one) => (lacks(one) ? tn('workforce.studio.build.missing', one.missing.length) : { as_it_began: word('build.asItBegan'), as_usual: word('build.asUsual') }[one.state] ?? null);
/** What several one after another agree on is said with the first of them. */
const noteOf = (one, n) => (lacks(one) || stands(one) !== (props.steps[n - 1] ? stands(props.steps[n - 1]) : null) ? stands(one) : null);
/** The skills are names of things, so each stands by itself. */
const namesOf = (one) => (one.key === 'skills' ? (props.names.skills ?? []).map((it) => inLocale(it, 'name', locale.value)).filter(Boolean) : []);
const linesOf = (one) => (namesOf(one).length > 0 ? told(one).slice(1) : told(one));

const mayLeave = useUnsaved(() => form.value?.[0]?.isChanged() === true);
const showIt = (key) => nextTick(() => document.getElementById(`step-${key}`)?.scrollIntoView?.({ block: 'start' }));
onMounted(() => { if (step.value && at.value > 0) showIt(step.value.key); });

/** @param {string|null} key null for none of them */
async function open(key) {
    if (!await mayLeave()) return;
    theirs.value = [];
    emit('saying', null);
    const from = step.value?.key;
    router.push({ query: { ...route.query, step: key ?? undefined } }).then(() => showIt(key ?? from));
}

async function send(said) {
    try {
        await props.send(said, step.value);
    } catch (error) {
        // Read again by whoever holds the record: what the other one wrote is shown beside what stands here.
        if (error?.payload?.problems?.includes('changed_meanwhile')) theirs.value = told(step.value);
        throw error;
    }
}
function goOn() {
    theirs.value = [];
    emit('saying', null);
    const after = props.steps[at.value + 1]?.key ?? null;
    router.push({ query: { ...route.query, step: after ?? undefined } }).then(() => { if (after) showIt(after); });
}
defineExpose({ open });
</script>

<template>
  <Story :label="word('build.steps')">
    <StoryPart v-for="(one, n) in steps" :id="`step-${one.key}`" :key="one.key" :title="inLocale(one, 'name', locale)" :note="n === at ? word('build.of', { n: n + 1, all: steps.length }) : noteOf(one, n)" :hue="lacks(one) ? 'amber' : n === at ? 'lime' : rests(one) ? 'graphite' : 'sky'" :open="lacks(one)">
      <div v-if="n === at" class="asks">
        <h3>{{ word(`asks.${one.key}.ask`) }}</h3>
        <StepForm
          ref="form" :step="one" :terms="terms" :choices="choices" :office="office" :send="send" :theirs="theirs" :may-reset="mayReset"
          :action="word(at === steps.length - 1 ? 'build.saveLast' : 'build.save')" @done="goOn" @opened="emit('opened')" @saying="(said) => emit('saying', said)"
        >
          <template #aside><UiButton @click="open(null)">{{ word('build.back') }}</UiButton></template>
        </StepForm>
      </div>
      <div v-else class="tells">
        <div class="tells__what">
          <p v-for="missing in one.missing ?? []" :key="missing.key" class="tells__lacks">{{ inLocale(missing, 'said', locale) }}</p>
          <ul v-if="namesOf(one).length > 0" class="tells__names"><li v-for="name in namesOf(one)" :key="name"><bdi>{{ name }}</bdi></li></ul>
          <p v-for="line in linesOf(one)" :key="line"><bdi>{{ isolateFigures(line) }}</bdi></p>
          <p v-if="told(one).length === 0 && !lacks(one)" class="tells__none">{{ word('build.nothingSaid') }}</p>
          <p v-for="thought in one.thoughts ?? []" :key="thought.key" class="tells__none">{{ inLocale(thought, 'said', locale) }}</p>
          <slot name="step" :step="one" />
        </div>
        <UiButton v-if="writes" size="sm" :aria-label="`${word('build.change')}: ${inLocale(one, 'name', locale)}`" @click="open(one.key)">{{ word('build.change') }}</UiButton>
      </div>
    </StoryPart>
  </Story>
</template>

<style scoped>
.story :deep(.part) { scroll-margin-block-start: calc(var(--frame-bar) + var(--space-7)); }
.asks { display: grid; gap: var(--space-2); max-width: 760px; }
.asks h3 { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.tells { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: start; gap: var(--space-3) var(--space-5); }
.tells__what { display: grid; gap: var(--space-1); min-width: 0; }
.tells p { margin: 0; max-width: 72ch; line-height: var(--leading-read); overflow-wrap: anywhere; }
.tells .tells__none { font-size: var(--type-1); color: var(--text-2); }
.tells .tells__lacks { color: var(--warning-text); font-weight: var(--weight-name); }
.tells__names { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0 0 var(--space-2); padding: 0; list-style: none; line-height: var(--leading-body); }
/* Where the paper is narrow the way to change a part stands beside its name, and its words have the whole line. */
@container story (max-width: 560px) {
    .tells { grid-template-columns: minmax(0, 1fr); }
    .tells > button { position: absolute; inset-block-start: -6px; inset-inline-end: 0; }
    .story :deep(.part__head) { padding-inline-end: calc(var(--space-8) + var(--space-6)); }
}
.tells__names li { padding: var(--space-1) var(--space-3); border-radius: var(--corner-inner); background: var(--up); }
</style>
