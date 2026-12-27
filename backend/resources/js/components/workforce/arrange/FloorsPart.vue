<script setup>
/* The floors from the roof down: which one is shown, another one, their order, and what each is called. */
import { computed } from 'vue';
import IconAct from './IconAct.vue';
import UiButton from '../../UiButton.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    layout: { type: Object, required: true },
    tools: { type: Object, default: null },
    floor: { type: String, default: null },
    names: { type: Map, required: true },
    seats: { type: Array, required: true },
    /** How many a house can have. */
    most: { type: Number, default: 12 },
});
defineEmits(['show', 'remove']);

const { t, tn } = useI18n();
const word = (key, values) => t(`workforce.arrange.floors.${key}`, values);
const pieces = (floor) => new Set(floor.rooms.flatMap((room) => (room.pieces ?? []).map(({ id }) => id)));
const floors = computed(() => props.layout.floors.map((floor, at) => {
    const here = pieces(floor);

    return { id: floor.id, at, name: props.names.get(floor.id), hand: Boolean(floor.hand), people: props.seats.filter(({ seat }) => seat && here.has(seat.split(':')[0])).length };
}).reverse());
const count = (people) => (people === 0 ? word('nobody') : isolateFigures(tn('workforce.arrange.people', people, { n: formatNumber(people) })));
</script>

<template>
  <div class="floors">
    <ol>
      <li v-for="one in floors" :key="one.id" :class="{ 'is-shown': one.id === floor }">
        <button type="button" class="floors__one" :aria-current="one.id === floor ? 'true' : null" @click="$emit('show', one.id)"><bdi>{{ one.name }}</bdi><small>{{ count(one.people) }}</small></button>
        <span class="floors__acts">
          <IconAct name="chevron" class="floors__up" :label="`${word('up')}: ${one.name}`" :disabled="tools === null || one.at === 0 || one.at === layout.floors.length - 1" @click="tools.moveFloor(one.id, one.at + 1)" />
          <IconAct name="chevron" class="floors__down" :label="`${word('down')}: ${one.name}`" :disabled="tools === null || one.at <= 1" @click="tools.moveFloor(one.id, one.at - 1)" />
          <IconAct name="sliders" :label="`${word('change')}: ${one.name}`" :disabled="tools === null" @click="tools.goTo(one.id)" />
          <IconAct name="bin" danger :label="`${word('remove')}: ${one.name}`" :disabled="tools === null || one.at === 0 || one.people > 0" @click="$emit('remove', one.id)" />
        </span>
      </li>
    </ol>
    <p>{{ word('how') }}</p>
    <div class="floors__add">
      <UiButton size="sm" :disabled="tools === null || layout.floors.length >= most" @click="tools.addFloor()">{{ word('add') }}</UiButton>
      <UiButton size="sm" :disabled="tools === null || layout.floors.length >= most || floor === null" @click="tools.addFloor({ like: floor })">{{ word('addLike') }}</UiButton>
    </div>
  </div>
</template>

<style scoped>
.floors { display: grid; gap: var(--space-3); }
ol { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1); padding: var(--space-1); border: 1px solid var(--border); border-radius: var(--radius-md); }
.is-shown { border-color: var(--hq-teal); background: var(--hq-tint); }
.floors__one { display: grid; flex: 1 1 110px; min-width: 0; padding: var(--space-1) var(--space-2); border: 0; border-radius: var(--radius-sm); background: transparent; color: var(--text); font: inherit; font-size: var(--type-1); font-weight: 500; text-align: start; cursor: pointer; overflow-wrap: anywhere; }
.floors__one:focus-visible { outline: 2px solid var(--brand-ink); }
.floors__one small { font-size: var(--type-0); font-weight: 400; color: var(--text-muted); }
.floors__acts { display: flex; }
.floors__up :deep(svg) { transform: rotate(-90deg); }
.floors__down :deep(svg) { transform: rotate(90deg); }
p { margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.floors__add { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
