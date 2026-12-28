<script setup>
/* A room by its fields: name, use, department, measures, floor and colour, its walls and doors, and what stands in it. */
import { computed, useId } from 'vue';
import MeasureField from './MeasureField.vue';
import NameFields from './NameFields.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { SIDES } from '../../../office/contract.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { piecesOf } from '../../../lib/workforce/arrange.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    taken: { type: Object, required: true },
    tools: { type: Object, required: true },
    /** `{ furniture, rooms, walls, finishes, tints, departments }`, as options. */
    words: { type: Object, required: true },
    /** Metres a wall can be long. */
    most: { type: Number, required: true },
});

const { t } = useI18n();
const word = (key, values) => t(`workforce.arrange.panel.${key}`, values);
const id = useId();
const room = computed(() => props.taken.value);
const set = (fields) => props.tools.set(props.taken.id, fields);
const none = (label) => [{ value: '', label }];
const choices = computed(() => [
    ['kind', props.words.rooms, room.value.kind], ['department', [...none(word('noDepartment')), ...props.words.departments], room.value.department ?? ''],
    ['finish', props.words.finishes, room.value.finish ?? 'oak'], ['tint', [...none(word('noTint')), ...props.words.tints], room.value.tint ?? ''],
]);
const change = (key, value) => set({ [key]: key === 'department' ? Number(value) || null : value || null });
const inside = computed(() => piecesOf(room.value));
const kindOf = (kind) => props.words.furniture.find(({ value }) => value === kind)?.label ?? kind;
const doors = computed(() => (room.value.doors ?? []).map((door, n) => ({ id: `${room.value.id}/${n + 1}`, says: isolateFigures(word('doorIn', { n: formatNumber(n + 1), side: word(`side.${door.side}`) })) })));
</script>

<template>
  <div class="fields">
    <NameFields class="fields__wide" :thing="room" @name="(names) => set({ names })" />
    <UiField v-for="[key, options, value] in choices" :key="key" :label="word(key === 'tint' ? 'roomTint' : key)" :for-id="`${id}-${key}`"><UiSelect :id="`${id}-${key}`" :model-value="value" :options="options" @update:model-value="(to) => change(key, to)" /></UiField>
    <MeasureField :most="most" :label="word('w')" :least="1.5" :model-value="room.w" @update:model-value="(w) => set({ w })" />
    <MeasureField :most="most" :label="word('d')" :least="1.5" :model-value="room.d" @update:model-value="(d) => set({ d })" />
    <MeasureField :most="most" :label="word('x')" :model-value="room.x" @update:model-value="(x) => set({ x })" />
    <MeasureField :most="most" :label="word('z')" :model-value="room.z" @update:model-value="(z) => set({ z })" />
    <h4 class="fields__wide">{{ word('walls') }}</h4>
    <UiField v-for="side in SIDES" :key="side" :label="word(`side.${side}`)" :for-id="`${id}-${side}`"><UiSelect :id="`${id}-${side}`" :model-value="room.walls?.[side] ?? 'open'" :options="words.walls" @update:model-value="(kind) => set({ walls: { [side]: kind } })" /></UiField>
    <div class="fields__wide has">
      <h4>{{ word('doors') }}</h4>
      <ul><li v-for="door in doors" :key="door.id"><button type="button" @click="tools.choose(door.id)">{{ door.says }}</button></li></ul>
      <UiButton size="sm" @click="tools.addDoor(taken.id)">{{ word('addDoor') }}</UiButton>
    </div>
    <div class="fields__wide has">
      <h4>{{ word('inside') }}</h4>
      <p v-if="inside.length === 0">{{ word('insideNone') }}</p>
      <ul><li v-for="piece in inside" :key="piece.id"><button type="button" @click="tools.choose(piece.id)">{{ kindOf(piece.kind) }}</button></li></ul>
    </div>
  </div>
</template>

<style scoped>
.fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); }
.fields__wide { grid-column: 1 / -1; }
h4 { margin: var(--space-1) 0 0; font-size: var(--type-1); font-weight: var(--weight-figure); }
.has { display: grid; justify-items: start; gap: var(--space-2); }
.has ul { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.has button:not(.btn) { padding: var(--space-1) var(--space-3); border-radius: var(--radius-sm); background: var(--surface); color: var(--text); font: inherit; font-size: var(--type-0); cursor: pointer; }
.has button:not(.btn):hover { border-color: var(--hq-chosen); }
.has button:not(.btn):focus-visible { outline: 2px solid var(--brand-ink); outline-offset: 1px; }
.has p { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
