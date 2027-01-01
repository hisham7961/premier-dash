<script setup>
/* What stands between the reader and relying on it, with what can be done about it here: it waits for a yes, something it rests on changed, or a correction took its place. */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { wordOf } from '../../../lib/workforce/memory.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    item: { type: Object, required: true },
    /** `waits | late | flagged | replaced`, as `whatStandsBetween` reads it. */
    matter: { type: String, required: true },
    acts: { type: Array, default: () => [] },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['act']);
const { t } = useI18n();
const word = (key) => t(`workforce.memory.item.${key}`);
const isFlagged = computed(() => props.item.flags.length > 0 && !props.item.withheld);
/** Something else that is so as well is never left out for the one that leads. */
const also = computed(() => [
    props.matter !== 'late' && props.item.out_of_date && { key: 'late', says: wordOf(t, 'outOfDate', props.item.out_of_date) },
    props.matter !== 'replaced' && props.item.replaced_by_id !== null && { key: 'replaced', says: word('replacedBy'), to: `/workforce/memory/${props.item.replaced_by_id}` },
    props.matter !== 'flagged' && isFlagged.value && { key: 'flagged', says: t('workforce.memory.flagged') },
].filter(Boolean));
const its = computed(() => ({
    waits: { ground: onSignal(props.acts.length > 0), title: t('workforce.memory.list.stands.waiting'), says: word('waitsFor') },
    late: { ground: { hue: 'amber' }, title: t('workforce.memory.list.stands.outdated'), says: wordOf(t, 'outOfDate', props.item.out_of_date) },
    flagged: { ground: { hue: 'amber' }, title: word('readFirst'), says: t('workforce.memory.flagged') },
    replaced: { ground: { hue: 'teal' }, title: word('readNow'), says: word('replacedBy'), to: `/workforce/memory/${props.item.replaced_by_id}` },
})[props.matter]);
</script>

<template>
  <Tile v-bind="its.ground" :title="its.title" :to="its.to ?? null" :grips="grips">
    <div class="rely">
      <p class="rely__says">{{ isolateFigures(its.says) }}</p>
      <p v-for="one in also" :key="one.key">{{ isolateFigures(one.says) }} <OpenableLink v-if="one.to" :to="one.to">{{ word('readNow') }}</OpenableLink></p>
      <div v-if="acts.length > 0" class="rely__acts"><UiButton v-for="(one, index) in acts" :key="one" :variant="index === 0 ? 'primary' : 'ghost'" @click="emit('act', one)">{{ t(`workforce.memory.act.${one}`) }}</UiButton></div>
    </div>
  </Tile>
</template>

<style scoped>
.rely { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; gap: var(--space-3); }
.rely p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.rely .rely__says { max-inline-size: 30ch; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.rely__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; }
</style>
