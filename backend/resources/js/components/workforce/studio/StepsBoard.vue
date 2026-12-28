<script setup>
/*
 * An employee or a template in its steps: all of them in words, or one of them as a question. Which one is open stands
 * in the address (`?step=skills`), so that a line of what is missing leads to its question and can be handed on.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import StepForm from './StepForm.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import UiSelect from '../../UiSelect.vue';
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
const emit = defineEmits(['opened']);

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
const options = computed(() => props.steps.map((one, n) => ({ value: one.key, label: `${n + 1}. ${inLocale(one, 'name', locale.value)}` })));
const stands = (one) => (one.missing?.length > 0 ? tn('workforce.studio.build.missing', one.missing.length) : { as_it_began: word('build.asItBegan'), as_usual: word('build.asUsual') }[one.state] ?? null);

const mayLeave = useUnsaved(() => form.value?.isChanged() === true);

/** @param {string|null} key null for all of them */
function open(key) {
    if (!mayLeave()) return;
    theirs.value = [];
    router.push({ query: { ...route.query, step: key ?? undefined } });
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
    const after = props.steps[at.value + 1]?.key ?? null;
    router.push({ query: { ...route.query, step: after ?? undefined } });
}
defineExpose({ open });
</script>

<template>
  <div v-if="step" class="fits"><div class="board">
    <nav class="board__steps" :aria-label="word('build.steps')">
      <ol>
        <li v-for="(one, n) in steps" :key="one.key">
          <button type="button" class="rail" :class="{ 'rail--on': n === at, 'rail--lacks': one.missing?.length > 0 }" :aria-current="n === at ? 'step' : null" @click="open(one.key)">
            <span class="rail__n" aria-hidden="true">{{ n + 1 }}</span>
            <span class="rail__words">{{ inLocale(one, 'name', locale) }}<small v-if="one.missing?.length > 0">{{ stands(one) }}</small></span>
          </button>
        </li>
      </ol>
      <UiButton size="sm" variant="ghost" @click="open(null)">{{ word('build.all') }}</UiButton>
    </nav>
    <div class="board__jump"><UiSelect :model-value="step.key" :options="options" :aria-label="word('build.steps')" @update:model-value="open" /></div>
    <section class="board__one" :aria-label="inLocale(step, 'name', locale)">
      <p class="board__count">{{ word('build.of', { n: at + 1, all: steps.length }) }}</p>
      <h2>{{ word(`asks.${step.key}.ask`) }}</h2>
      <StepForm
        :key="step.key" ref="form" :step="step" :terms="terms" :choices="choices" :office="office" :send="send" :theirs="theirs" :may-reset="mayReset"
        :action="word(at === steps.length - 1 ? 'build.saveLast' : 'build.save')" @done="goOn" @opened="emit('opened')"
      >
        <template #aside><UiButton @click="open(null)">{{ word('build.back') }}</UiButton></template>
      </StepForm>
    </section>
  </div></div>
  <ol v-else class="all">
    <li v-for="one in steps" :key="one.key" class="all__one">
      <div class="all__head">
        <h3>{{ inLocale(one, 'name', locale) }}</h3>
        <span v-if="stands(one)" class="all__stands" :class="{ 'all__stands--lacks': one.missing?.length > 0 }"><UiIcon v-if="one.missing?.length > 0" name="alert" :size="14" />{{ stands(one) }}</span>
        <UiButton v-if="writes" size="sm" :aria-label="`${word('build.change')}: ${inLocale(one, 'name', locale)}`" @click="open(one.key)">{{ word('build.change') }}</UiButton>
      </div>
      <p v-for="line in told(one)" :key="line" class="all__line"><bdi>{{ isolateFigures(line) }}</bdi></p>
      <p v-if="told(one).length === 0 && !(one.missing?.length > 0)" class="all__none">{{ word('build.nothingSaid') }}</p>
      <p v-for="lacks in one.missing ?? []" :key="lacks.key" class="all__lacks">{{ inLocale(lacks, 'said', locale) }}</p>
      <p v-for="thought in one.thoughts ?? []" :key="thought.key" class="all__none">{{ inLocale(thought, 'said', locale) }}</p>
      <slot name="step" :step="one" />
    </li>
  </ol>
</template>

<style scoped>
/* The list of the steps stands beside the question where there is room for both, wherever the board is put. */
.fits { container-type: inline-size; }
.board { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: var(--space-6); align-items: start; }
.board__steps ol, .all { list-style: none; margin: 0 0 var(--space-2); padding: 0; }
.board__jump { display: none; }
.board__one { min-width: 0; max-width: 720px; }
.board__one h2 { font-weight: 500; margin: var(--space-1) 0 var(--space-2); font-size: var(--type-4); line-height: var(--leading-head); }
.board__count { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.rail { display: grid; grid-template-columns: 26px minmax(0, 1fr); gap: var(--space-2); align-items: start; width: 100%; min-height: 40px; padding: var(--space-2); border: 0; border-radius: var(--radius-sm); background: none; color: var(--text-muted); font: inherit; font-size: var(--type-1); line-height: var(--leading-body); text-align: start; cursor: pointer; }
.rail:hover { background: var(--surface-sunken); color: var(--text); }
.rail--on { background: var(--brand-50); color: var(--text); font-weight: 500; }
.rail__n { display: grid; place-items: center; width: 24px; height: 24px; border: 1px solid var(--border-strong); border-radius: var(--corner-pill); font-size: var(--type-0); font-variant-numeric: tabular-nums; }
.rail--on .rail__n { border-color: var(--brand-ink); }
.rail__words small { display: block; font-weight: 400; font-size: var(--type-0); color: var(--warning-text); }
.all__one { padding: var(--space-4) 0; border-block-end: 1px solid var(--border); }
.all__one:last-child { border-block-end: 0; }
.all__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin-block-end: var(--space-1); }
.all__head h3 { margin: 0; font-size: var(--type-2); font-weight: 500; }
.all__head > button { margin-inline-start: auto; }
.all__stands { display: inline-flex; align-items: center; gap: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
.all__stands--lacks { color: var(--warning-text); font-weight: 500; }
.all__line, .all__none, .all__lacks { margin: 0; max-width: 78ch; line-height: var(--leading-read); }
.all__none { font-size: var(--type-1); color: var(--text-muted); }
.all__lacks { color: var(--warning-text); }
@container (max-width: 760px) {
    .board { grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
    .board__steps { display: none; }
    .board__jump { display: block; }
}
</style>
