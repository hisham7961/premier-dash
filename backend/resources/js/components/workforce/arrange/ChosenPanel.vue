<script setup>
/*
 * What is chosen in the picture, by its fields and with every tool as a button. With nothing chosen the rooms of the
 * floor stand here: from them everything can be reached and changed without the picture.
 */
import { computed, useId } from 'vue';
import ByHand from './ByHand.vue';
import MeasureField from './MeasureField.vue';
import NameFields from './NameFields.vue';
import PieceFields from './PieceFields.vue';
import RoomFields from './RoomFields.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { SIDES } from '../../../office/contract.js';
import { FURNITURE } from '../../../office/plan.js';
import { canGoByItself, isOfTheOffice } from '../../../lib/workforce/arrange.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `Taken` of the engine, or null. */
    taken: { type: Object, default: null },
    tools: { type: Object, default: null },
    layout: { type: Object, required: true },
    /** The floor that is shown. */
    floor: { type: String, default: null },
    names: { type: Map, required: true },
    words: { type: Object, required: true },
    /** What the server lets a house have at most. */
    most: { type: Object, required: true },
    sitting: { type: Map, required: true },
});
defineEmits(['remove', 'giveBack', 'keepAsSet']);

const { t, tn } = useI18n();
const word = (key, values) => t(`workforce.arrange.panel.${key}`, values);
const id = useId();
const kind = computed(() => props.taken?.kind ?? null);
const rooms = computed(() => props.layout.floors.find((one) => one.id === props.floor)?.rooms ?? []);
const title = computed(() => {
    const { piece, id: name } = props.taken;
    if (kind.value === 'piece') return props.words.furniture.find(({ value }) => value === piece.kind)?.label ?? piece.kind;

    return kind.value === 'door' ? word('door') : props.names.get(name) ?? word(kind.value);
});
const more = computed(() => (props.taken?.all?.length ?? 1) - 1);
/** The floor or the room itself, as the engine tells it. */
const thing = computed(() => props.taken?.value ?? null);
const mayGo = computed(() => (kind.value === 'room' ? isOfTheOffice(thing.value) : canGoByItself(thing.value)));
const stays = computed(() => (kind.value === 'piece' ? Boolean(FURNITURE[props.taken.piece.kind].way) : kind.value === 'floor' && props.layout.floors[0].id === props.taken.id));
const set = (fields) => props.tools.set(props.taken.id, fields);
</script>

<template>
  <div v-if="taken === null" class="panel">
    <h3>{{ word('rooms') }}</h3>
    <p class="panel__note">{{ word('nothing') }}</p>
    <ul class="panel__rooms"><li v-for="room in rooms" :key="room.id"><button type="button" :disabled="tools === null" @click="tools.goTo(room.id)"><bdi>{{ names.get(room.id) }}</bdi></button></li></ul>
  </div>
  <div v-else class="panel">
    <header><h3><bdi>{{ title }}</bdi></h3><UiButton size="sm" variant="ghost" @click="tools.choose(null)">{{ word('leave') }}</UiButton></header>
    <p v-if="more > 0" class="panel__note">{{ isolateFigures(tn('workforce.arrange.panel.more', more, { n: formatNumber(more) })) }}</p>
    <PieceFields v-if="kind === 'piece'" :taken="taken" :tools="tools" :words="words" :most="most.metres" :sitting="sitting" />
    <RoomFields v-else-if="kind === 'room'" :taken="taken" :tools="tools" :words="words" :most="most.metres" />
    <div v-else-if="kind === 'door'" class="panel__two">
      <UiField :label="word('wall')" :for-id="`${id}-side`"><UiSelect :id="`${id}-side`" :model-value="taken.door.side" :options="SIDES.map((side) => ({ value: side, label: word(`side.${side}`) }))" @update:model-value="(side) => set({ side })" /></UiField>
      <MeasureField :label="word('at')" :most="most.metres" :model-value="taken.door.at" @update:model-value="(at) => set({ at })" />
      <MeasureField :label="word('width')" :least="0.8" :most="6" :model-value="taken.door.width" @update:model-value="(width) => set({ width })" />
      <UiField :label="word('leaf')" :for-id="`${id}-leaf`"><UiSelect :id="`${id}-leaf`" :model-value="taken.door.leaf === false ? 'no' : 'yes'" :options="[{ value: 'yes', label: word('leafYes') }, { value: 'no', label: word('leafNo') }]" @update:model-value="(leaf) => set({ leaf: leaf === 'yes' ? null : false })" /></UiField>
    </div>
    <NameFields v-else :thing="thing" @name="(own) => set({ names: own })" />
    <ByHand v-if="kind === 'room' || kind === 'floor'" :what="kind" :hand="Boolean(thing.hand)" :may-go-by-itself="mayGo" @keep="set({ hand: true })" @giveBack="$emit('giveBack')" />
    <div class="panel__acts">
      <template v-if="kind === 'piece' && !stays"><UiButton size="sm" @click="tools.turn()">{{ word('turnIt') }}</UiButton><UiButton size="sm" @click="tools.copy()">{{ word('copy') }}</UiButton></template>
      <template v-if="kind === 'room'"><UiButton size="sm" @click="tools.copy()">{{ word('copy') }}</UiButton><UiButton size="sm" @click="$emit('keepAsSet')">{{ word('keepAsSet') }}</UiButton></template>
      <UiButton v-if="!stays" size="sm" variant="danger-quiet" @click="$emit('remove')">{{ word('remove') }}</UiButton>
      <p v-else class="panel__note">{{ word(kind === 'floor' ? 'groundStays' : 'wayStays') }}</p>
    </div>
  </div>
</template>

<style scoped>
.panel { display: grid; gap: var(--space-3); }
.panel header { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); }
h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.panel__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.panel__two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); }
.panel__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.panel__rooms { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.panel__rooms button { width: 100%; min-height: 44px; padding: var(--space-2) var(--space-4); border: 0; border-radius: var(--corner-inner); background: var(--up); color: var(--text); font: inherit; font-size: var(--type-1); text-align: start; cursor: pointer; }
.panel__rooms button:hover { color: var(--on-bone); background: var(--bone); }
.panel__rooms button:focus-visible { outline: 2px solid var(--brand-ink); outline-offset: 1px; }
</style>
