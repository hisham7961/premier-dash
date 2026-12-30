<script setup>
/*
 * One step of a connector: a box for each word that is written often, what is missing said at its box, and the rest of the step as
 * text behind its name. Where a step has a part for each kind of data one of them is in hand, and all of them are kept together.
 */
import { computed, reactive, ref, watch } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import FieldRows from './FieldRows.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { BOXES, boxesFor, restOf, shown, valueAt, whole } from '../../../lib/enterprise/builder.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    step: { type: Object, required: true },
    /** Every dataset there is, with its fields. */
    known: { type: Array, required: true },
    busy: { type: Boolean, default: false },
    mayWrite: { type: Boolean, default: false },
});
const emit = defineEmits(['keep']);
const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.form.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const broken = ref(false);

/** The step itself and each of its datasets: the boxes as typed, and the text beside them. */
const parts = reactive([]);
const isFields = computed(() => props.step.key === 'fields');
/** Grows with each step that comes from the server, so that what stands in the boxes is always of that one. */
const turn = ref(0);
const boxesOf = (kind) => BOXES[props.step.key]?.[kind] ?? [];
const partOf = (key, value, kind) => {
    const boxes = boxesFor(boxesOf(kind), value);

    return { key, values: Object.fromEntries(boxesOf(kind).map((box) => [box.at, shown(valueAt(value, box.at), box)])), rest: restOf(value, isFields.value ? [{ at: 'map' }] : boxes), first: value, map: value.map ?? {} };
};
const takesDatasets = computed(() => props.step.words.of_a_dataset.length > 0);

watch(() => props.step, ({ part }) => {
    const { datasets = {}, ...own } = part;
    parts.splice(0, parts.length, ...(props.step.words.own.length > 0 ? [partOf(null, own, 'own')] : []), ...Object.entries(datasets).map(([key, one]) => partOf(key, one, 'dataset')));
    broken.value = false;
    turn.value += 1;
}, { immediate: true });

const nameOf = (key) => { const one = props.known.find((set) => set.key === key); return one ? say(one.name) : key; };
const free = computed(() => props.known.filter(({ key }) => !parts.some((one) => one.key === key)).map(({ key, name }) => ({ value: key, label: say(name) })));
const added = ref('');
const add = () => { if (added.value !== '') { parts.push(partOf(added.value, { ask: { path: '/' }, rows: '' }, 'dataset')); inHand.value = added.value; added.value = ''; } };
/** Which kind of data is in hand; with one of them alone nothing is chosen. */
const inHand = ref(null);
const sets = computed(() => parts.filter(({ key }) => key !== null).map(({ key }) => key));
const shownSet = computed(() => (sets.value.includes(inHand.value) ? inHand.value : sets.value.find((key) => props.step.problems.some(({ at }) => at.startsWith(`datasets.${key}.`))) ?? sets.value[0] ?? null));
const tabs = computed(() => sets.value.map((key) => {
    const lacks = props.step.problems.filter(({ at }) => at.startsWith(`datasets.${key}.`)).length;

    return { value: key, label: lacks > 0 ? `${nameOf(key)}: ${tn('enterprise.builder.writing.wrong', lacks)}` : nameOf(key) };
}));
const takeOut = (key) => parts.splice(parts.findIndex((one) => one.key === key), 1);

/** Which boxes stand for what is typed now: another kind of sign-in asks for other words. */
const boxesNow = (one) => {
    const kind = one.key === null ? 'own' : 'dataset';
    const now = whole('', boxesOf(kind), one.values) ?? {};

    return boxesOf(kind).filter((box) => (box.when === undefined || box.when(now)) && boxesFor([{ ...box, when: undefined }], one.first).length > 0);
};
/** What is missing, at its box: the box of that very place, or the first one of the part that is missing whole. */
const placeOf = (one, at) => (one.key === null ? at : at.startsWith(`datasets.${one.key}.`) ? at.slice(`datasets.${one.key}.`.length) : null);
const wrongAt = computed(() => {
    const told = new Map();
    for (const problem of props.step.problems) {
        for (const one of parts) {
            const at = placeOf(one, problem.at);
            const box = at === null || isFields.value ? null : boxesNow(one).find((its) => its.at === at) ?? boxesNow(one).find((its) => its.at.startsWith(`${at}.`));
            if (box) { told.set(id(one, box), [...(told.get(id(one, box)) ?? []), problem]); break; }
        }
    }

    return told;
});
const errorOf = (one, box) => wrongAt.value.get(id(one, box))?.map((problem) => say(problem.says)).join(' ') ?? null;
/** What has no box here is told over them. */
const elsewhere = computed(() => { const said = new Set([...wrongAt.value.values()].flat()); return props.step.problems.filter((one) => !said.has(one) && !(isFields.value && /^datasets\.[^.]+\.map\./.test(one.at))); });
const ofFields = (key) => Object.fromEntries(props.step.problems.filter(({ at }) => at.startsWith(`datasets.${key}.map.`)).map((one) => [one.at.slice(`datasets.${key}.map.`.length), say(one.says)]));
const id = (one, box) => `step-${one.key ?? 'own'}-${box.at.replaceAll('.', '-')}`;

function keep() {
    const told = parts.map((one) => [one.key, isFields.value ? { ...whole(one.rest, [], {}), map: one.map } : whole(one.rest, boxesNow(one), one.values)]);
    broken.value = told.some(([, one]) => one === null) || parts.some((one) => one.map === null);
    if (broken.value) return;
    const own = told.find(([key]) => key === null)?.[1] ?? {};
    emit('keep', takesDatasets.value ? { ...own, datasets: Object.fromEntries(told.filter(([key]) => key !== null)) } : own);
}
</script>

<template>
  <form class="step" @submit.prevent="keep">
    <p class="says">{{ say(step.says) }}</p>
    <AlertBanner v-if="elsewhere.length > 0" tone="warning" :title="word('wrong')">
      <ul class="faults"><li v-for="one in elsewhere" :key="one.at + one.why"><b>{{ say(one.where) }}</b> {{ say(one.says) }}</li></ul>
    </AlertBanner>
    <AlertBanner v-if="broken" tone="danger" :body="word('noJson')" />

    <SegmentedTabs v-if="tabs.length > 1" class="tabs" :model-value="shownSet" :options="tabs" :aria-label="word('partsLabel')" @update:model-value="inHand = $event" />
    <fieldset v-for="one in parts" v-show="one.key === null || one.key === shownSet" :key="`${one.key ?? 'own'}-${turn}`" class="part" :disabled="!mayWrite">
      <legend v-if="one.key !== null && tabs.length === 1">{{ nameOf(one.key) }}</legend><legend v-else-if="one.key !== null" class="heard">{{ nameOf(one.key) }}</legend>
      <FieldRows v-if="isFields" :problems="ofFields(one.key)" :dataset="known.find((set) => set.key === one.key)" :map="one.map" @change="one.map = $event" />
      <div v-else class="boxes">
        <UiField v-for="box in boxesNow(one)" :key="box.at" :label="word(`at.${box.at}`)" :for-id="id(one, box)" :error="errorOf(one, box)" :class="{ wide: ['lines', 'pairs', 'long'].includes(box.as) }">
          <UiSelect v-if="box.as === 'choice'" :id="id(one, box)" v-model="one.values[box.at]" :placeholder="word('choose')" :options="box.options.map((value) => ({ value, label: word(`${box.of}.${value}`) }))" />
          <UiTextArea v-else-if="['lines', 'pairs', 'long'].includes(box.as)" :id="id(one, box)" v-model="one.values[box.at]" :rows="3" :dir="box.code ? 'ltr' : undefined" :class="{ code: box.code }" />
          <UiInput v-else :id="id(one, box)" v-model="one.values[box.at]" :type="box.as === 'day' ? 'date' : 'text'" :numeric="box.as === 'number'" :dir="box.code ? 'ltr' : undefined" :class="{ code: box.code }" />
        </UiField>
      </div>
      <FoldedPart :label="word('rest')" :says="word('restSays')">
        <UiField :label="word('restOf', { words: (one.key === null ? step.words.own : step.words.of_a_dataset).filter(({ as }) => as === 'text').map(({ name }) => say(name)).reduce((line, name) => inOneLine([line, name], locale), '') || word('nothingMore') })" :for-id="`rest-${one.key ?? 'own'}`">
          <UiTextArea :id="`rest-${one.key ?? 'own'}`" v-model="one.rest" :rows="8" dir="ltr" class="code" />
        </UiField>
      </FoldedPart>
      <UiButton v-if="step.key === 'questions' && mayWrite" size="sm" variant="danger-quiet" @click="takeOut(one.key)">{{ word('takeOut') }}</UiButton>
    </fieldset>
    <p v-if="takesDatasets && !parts.some(({ key }) => key !== null)" class="says">{{ word(step.key === 'questions' ? 'noQuestion' : 'questionsFirst') }}</p>

    <div v-if="step.key === 'questions' && mayWrite" class="adds">
      <UiField :label="word('addDataset')" for-id="add-dataset"><UiSelect id="add-dataset" v-model="added" :placeholder="word('choose')" :options="free" /></UiField>
      <UiButton :disabled="added === ''" @click="add">{{ word('add') }}</UiButton>
    </div>
    <div v-if="mayWrite"><UiButton type="submit" variant="primary" :loading="busy">{{ word('keep') }}</UiButton></div>
  </form>
</template>

<style scoped>
.step { display: grid; gap: var(--space-5); min-inline-size: 0; }
.says { margin: 0; color: var(--text-2); font-size: var(--type-2); line-height: var(--leading-body); max-inline-size: 70ch; }
.faults { margin: 0; padding-inline-start: var(--space-4); line-height: var(--leading-body); }
.tabs { justify-self: start; max-inline-size: 100%; }
.part { display: grid; gap: var(--space-5); margin: 0; padding: 0; border: 0; min-inline-size: 0; }
.part legend { margin-block-end: var(--space-3); padding: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.part legend.heard { position: absolute; overflow: hidden; width: 1px; height: 1px; margin: 0; clip-path: inset(50%); }
.boxes { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: var(--space-5) var(--space-4); }
.wide { grid-column: 1 / -1; }
.code :deep(textarea), .code :deep(input), textarea.code, input.code { font-family: var(--font-mono, ui-monospace, monospace); font-size: var(--type-1); }
.adds { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3); padding-block-start: var(--space-5); border-block-start: 1px solid var(--border); }
.adds > :first-child { flex: 0 1 320px; }
</style>
