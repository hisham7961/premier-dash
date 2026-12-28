<script setup>
/* What tells this building from another: its stone, its wood, its metal, and how large every floor is. */
import { computed, useId } from 'vue';
import MeasureField from './MeasureField.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    layout: { type: Object, required: true },
    tools: { type: Object, default: null },
    /** `character` of `GET layout/choices`: `stone_warm` is the stone `warm`. */
    character: { type: Object, required: true },
    /** `most` of the same answer. */
    most: { type: Object, required: true },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.arrange.building.${key}`);
const id = useId();
const FIRST = { stone: 'warm', wood: 'walnut', accent: 'brass' };
const lists = computed(() => Object.entries(props.character).map(([what, options]) => ({
    what, now: props.layout.character?.[what] ?? FIRST[what], options: options.map((one) => ({ value: one.key.slice(what.length + 1), label: inLocale(one, 'label', locale.value) })),
})));
const house = computed(() => props.layout.floors[0]);
</script>

<template>
  <div class="building">
    <UiField v-for="{ what, now, options } in lists" :key="what" :label="word(what)" :for-id="`${id}-${what}`"><UiSelect :id="`${id}-${what}`" :model-value="now" :options="options" :disabled="tools === null" @update:model-value="(key) => tools.character({ [what]: key })" /></UiField>
    <h3>{{ word('measures') }}</h3>
    <p>{{ word('how') }}</p>
    <div class="building__three">
      <MeasureField :label="word('width')" :least="6" :most="most.metres" :disabled="tools === null" :model-value="house.width" @update:model-value="(width) => tools.house({ width })" />
      <MeasureField :label="word('depth')" :least="6" :most="most.metres" :disabled="tools === null" :model-value="house.depth" @update:model-value="(depth) => tools.house({ depth })" />
      <MeasureField :label="word('cut')" :most="most.cut" :disabled="tools === null" :model-value="house.cut ?? 0" @update:model-value="(cut) => tools.house({ cut })" />
    </div>
  </div>
</template>

<style scoped>
.building { display: grid; gap: var(--space-3); }
h3 { margin: var(--space-2) 0 0; font-size: var(--type-1); font-weight: var(--weight-figure); }
p { margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.building__three { display: grid; grid-template-columns: repeat(auto-fit, minmax(96px, 1fr)); gap: var(--space-3); }
</style>
