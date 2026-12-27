<script setup>
/* One step of a connector: a box for each word that is written often, the rest of the step as text, and what is wrong with it. */
import { computed, reactive, ref, watch } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import FieldRows from './FieldRows.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { BOXES, boxesFor, restOf, shown, valueAt, whole } from '../../../lib/enterprise/builder.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    step: { type: Object, required: true },
    /** Every dataset there is, with its fields. */
    known: { type: Array, required: true },
    busy: { type: Boolean, default: false },
    mayWrite: { type: Boolean, default: false },
});
const emit = defineEmits(['keep']);
const { t, locale } = useI18n();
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
const add = () => { if (added.value !== '') { parts.push(partOf(added.value, { ask: { path: '/' }, rows: '' }, 'dataset')); added.value = ''; } };
const takeOut = (key) => parts.splice(parts.findIndex((one) => one.key === key), 1);

/** Which boxes stand for what is typed now: another kind of sign-in asks for other words. */
const boxesNow = (one) => {
    const kind = one.key === null ? 'own' : 'dataset';
    const now = whole('', boxesOf(kind), one.values) ?? {};

    return boxesOf(kind).filter((box) => (box.when === undefined || box.when(now)) && boxesFor([{ ...box, when: undefined }], one.first).length > 0);
};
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
    <AlertBanner v-if="step.problems.length > 0" tone="warning" :title="word('wrong')">
      <ul class="faults"><li v-for="one in step.problems" :key="one.at + one.why"><b>{{ say(one.where) }}</b> {{ say(one.says) }}</li></ul>
    </AlertBanner>
    <AlertBanner v-if="broken" tone="danger" :body="word('noJson')" />

    <fieldset v-for="one in parts" :key="`${one.key ?? 'own'}-${turn}`" class="part" :disabled="!mayWrite">
      <legend v-if="one.key !== null">{{ nameOf(one.key) }}</legend>
      <FieldRows v-if="isFields" :dataset="known.find((set) => set.key === one.key)" :map="one.map" @change="one.map = $event" />
      <div v-else class="boxes">
        <UiField v-for="box in boxesNow(one)" :key="box.at" :label="word(`at.${box.at}`)" :for-id="id(one, box)" :class="{ wide: ['lines', 'pairs', 'long'].includes(box.as) }">
          <UiSelect v-if="box.as === 'choice'" :id="id(one, box)" v-model="one.values[box.at]" :placeholder="word('choose')" :options="box.options.map((value) => ({ value, label: word(`${box.of}.${value}`) }))" />
          <UiTextArea v-else-if="['lines', 'pairs', 'long'].includes(box.as)" :id="id(one, box)" v-model="one.values[box.at]" :rows="3" :dir="box.code ? 'ltr' : undefined" :class="{ code: box.code }" />
          <UiInput v-else :id="id(one, box)" v-model="one.values[box.at]" :type="box.as === 'day' ? 'date' : 'text'" :numeric="box.as === 'number'" :dir="box.code ? 'ltr' : undefined" :class="{ code: box.code }" />
        </UiField>
      </div>
      <FoldedPart :label="word('rest')" :says="word('restSays')">
        <UiField :label="word('restOf', { words: (one.key === null ? step.words.own : step.words.of_a_dataset).filter(({ as }) => as === 'text').map(({ name }) => say(name)).join(locale === 'ar' ? '، ' : ', ') || word('nothingMore') })" :for-id="`rest-${one.key ?? 'own'}`">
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
.step { display: grid; gap: var(--space-4); min-inline-size: 0; }
.says { margin: 0; color: var(--text-muted); font-size: var(--type-1); max-inline-size: 70ch; }
.faults { margin: 0; padding-inline-start: var(--space-4); line-height: var(--leading-body); }
.part { display: grid; gap: var(--space-4); margin: 0; padding: var(--space-4); border: 1px solid var(--border); border-radius: var(--radius-lg); min-inline-size: 0; }
.part legend { padding-inline: var(--space-2); font-weight: 500; }
.boxes { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: var(--space-4); }
.wide { grid-column: 1 / -1; }
.code :deep(textarea), .code :deep(input), textarea.code, input.code { font-family: var(--font-mono, ui-monospace, monospace); font-size: var(--type-1); }
.adds { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3); }
.adds > :first-child { flex: 0 1 320px; }
</style>
