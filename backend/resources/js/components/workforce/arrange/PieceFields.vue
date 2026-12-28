<script setup>
/* A piece of furniture by its fields: what it is, where it stands, how it is turned, its colour, and who sits at it. */
import { computed, useId } from 'vue';
import MeasureField from './MeasureField.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WhoLine from '../shared/WhoLine.vue';
import { FURNITURE } from '../../../office/plan.js';
import { alike } from '../../../office/arrange/catalogue.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    taken: { type: Object, required: true },
    tools: { type: Object, required: true },
    /** Lists of the server with their words in this language: `{ furniture, tints }`, as options. */
    words: { type: Object, required: true },
    /** Metres a house can be long. */
    most: { type: Number, required: true },
    /** Whoever sits in the house as `WhoLine` takes them, by their key. */
    sitting: { type: Map, required: true },
});

const { t } = useI18n();
const word = (key) => t(`workforce.arrange.panel.${key}`);
const id = useId();
const piece = computed(() => props.taken.piece);
const kinds = computed(() => props.words.furniture.filter(({ value }) => value === piece.value.kind || alike(piece.value.kind).includes(value)));
const people = computed(() => (props.taken.figures ?? []).map((key) => props.sitting.get(key)).filter(Boolean));
const isDesk = computed(() => FURNITURE[piece.value.kind].seats.some(({ kind }) => kind === 'work'));
const set = (fields) => props.tools.set(props.taken.id, fields);
</script>

<template>
  <div class="fields">
    <UiField v-if="kinds.length > 1" class="fields__wide" :label="word('kind')" :for-id="`${id}-kind`"><UiSelect :id="`${id}-kind`" :model-value="piece.kind" :options="kinds" @update:model-value="(kind) => tools.exchange(taken.id, kind)" /></UiField>
    <MeasureField :label="word('x')" :most="most" :model-value="piece.x" @update:model-value="(x) => set({ x })" />
    <MeasureField :label="word('z')" :most="most" :model-value="piece.z" @update:model-value="(z) => set({ z })" />
    <MeasureField :label="word('turn')" :most="359" :model-value="piece.turn ?? 0" @update:model-value="(turn) => set({ turn })" />
    <UiField :label="word('tint')" :for-id="`${id}-tint`"><UiSelect :id="`${id}-tint`" :model-value="piece.tint ?? ''" :options="[{ value: '', label: word('asRoom') }, ...words.tints]" @update:model-value="(tint) => set({ tint: tint || null })" /></UiField>
    <div v-if="isDesk" class="fields__wide sits">
      <h4>{{ word('sits') }}</h4>
      <ul v-if="people.length > 0"><li v-for="who in people" :key="who.id"><WhoLine :who="who" :size="32" plain /></li></ul>
      <p v-else>{{ word('free') }}</p>
      <p class="sits__how">{{ word('sitsHow') }}</p>
    </div>
  </div>
</template>

<style scoped>
.fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); }
.fields__wide { grid-column: 1 / -1; }
h4 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-figure); }
ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
p { margin: 0; font-size: var(--type-1); }
.sits__how { margin-block-start: var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
</style>
