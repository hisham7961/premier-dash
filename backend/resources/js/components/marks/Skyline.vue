<script setup>
/*
 * What was agreed as houses beside each other: each as wide as it weighs and as many floors high as it has to come through before it counts.
 * A floor that is shown is full, one that only follows from others is hatched in its hue, one nobody tells is hatched in grey, and one that is
 * not there yet is an outline. So a whole house is a thing that is done, and the ground they take together is how far all of it is. The words
 * stand beside it on the page, and a house is pressed to go to its own.
 *
 *     <Skyline :floors="[{ key, name }]" :houses="[{ key, name, says, weight, floors: ['full' | 'open' | 'unknown' | 'empty'] }]" :label="…" @press="read" />
 */
import { computed, ref } from 'vue';
import Stretch from './Stretch.vue';
import { useWidth } from '../charts/width.js';

const props = defineProps({
    /** From the ground up. */
    floors: { type: Array, required: true },
    houses: { type: Array, required: true },
    label: { type: String, required: true },
    chosen: { type: [String, Number], default: null },
    hue: { type: String, default: 'teal' },
});
defineEmits(['press']);

const host = ref(null);
const width = useWidth(host, 600);
/** How wide a letter of a name is, and the least room a name that stands upright takes. */
const LETTER = 8;
const LINE = 16;
const sum = computed(() => props.houses.reduce((all, { weight }) => all + Number(weight), 0) || 1);
const drawn = computed(() => props.houses.map((one) => {
    const wide = (Number(one.weight) / sum.value) * (width.value - props.houses.length * 4);
    const nameStands = [...String(one.name)].length * LETTER <= wide ? 'level' : wide >= LINE ? 'upright' : null;

    return { ...one, nameStands };
}));
</script>

<template>
  <div class="sky" role="group" :aria-label="label" :style="{ '--floors': floors.length }">
    <ol class="sky__floors" aria-hidden="true"><li v-for="floor in [...floors].reverse()" :key="floor.key">{{ floor.name }}</li></ol>
    <ul ref="host" class="sky__houses">
      <li v-for="house in drawn" :key="house.key" :style="{ flexGrow: house.weight }">
        <button type="button" :aria-label="house.says" :aria-pressed="house.key === chosen" @click="$emit('press', house.key)">
          <span class="sky__house" aria-hidden="true"><Stretch v-for="(look, n) in house.floors" :key="n" :look="look" :hue="hue" :round="5" class="sky__floor" /></span>
          <bdi v-if="house.nameStands" class="sky__name" :class="`sky__name--${house.nameStands}`" aria-hidden="true">{{ house.name }}</bdi>
        </button>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.sky { --floor: 38px; display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-4); align-items: start; }
.sky ol, .sky ul { margin: 0; padding: 0; list-style: none; }
.sky__floors { display: grid; grid-auto-rows: var(--floor); font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); }
.sky__floors li { display: flex; align-items: center; max-inline-size: 9em; }
.sky__houses { display: flex; gap: var(--space-1); min-inline-size: 0; }
.sky__houses li { flex-basis: 0; min-inline-size: 0; }
.sky button { display: grid; gap: var(--space-2); justify-items: center; inline-size: 100%; padding: 0; font: inherit; color: inherit; background: none; border: 0; cursor: pointer; }
.sky__house { display: flex; flex-direction: column-reverse; gap: var(--space-1); inline-size: 100%; block-size: calc(var(--floor) * var(--floors)); }
.sky__floor { flex: none; block-size: calc(var(--floor) - var(--space-1)); }
.sky__name { overflow: hidden; max-inline-size: 100%; font-size: var(--type-0); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text-2); }
.sky__name--level { white-space: nowrap; }
.sky__name--upright { max-block-size: 112px; writing-mode: vertical-rl; white-space: nowrap; text-overflow: ellipsis; }
.sky button:is(:hover, :focus-visible, [aria-pressed='true']) .sky__name { color: var(--text); text-decoration: underline; text-underline-offset: 3px; }
@media (max-width: 640px) {
    .sky { gap: var(--space-2); }
    .sky__floors li { max-inline-size: 6.5em; }
}
</style>
