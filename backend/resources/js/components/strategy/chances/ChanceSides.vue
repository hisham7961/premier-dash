<script setup>
/*
 * What is known of every side. Those told in one word stand beside each other on one scale, those told in words under them, and the ones nobody
 * spoke of are named together at the end, each the press that judges it. What most of them stand on is said once, over them.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChanceSide from './ChanceSide.vue';
import UiButton from '../../UiButton.vue';
import { IN_LEVELS } from '../../../lib/strategy/chances.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Those that are read here, as `sidesOf` made them. */
    sides: { type: Array, required: true },
    usual: { type: Object, required: true },
    mayJudge: { type: Boolean, default: false },
});
defineEmits(['judge']);
const { t } = useI18n();
const word = (key, values) => t(`strategy.chances.says.${key}`, values);
const isShort = (side) => IN_LEVELS.includes(side.key) || side.key === 'timing';
const levels = computed(() => props.sides.filter((side) => !side.isOpen && isShort(side)));
const told = computed(() => props.sides.filter((side) => !side.isOpen && !isShort(side)));
const open = computed(() => props.sides.filter((side) => side.isOpen));
const isUntouched = computed(() => open.value.length === props.sides.length);
const once = computed(() => [props.usual.basis ? word('usual', { basis: props.usual.basis }) : null, props.usual.who].filter(Boolean));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="isUntouched ? null : word('note')">
    <div class="sides">
      <div v-if="levels.length > 0" class="sides__levels"><ChanceSide v-for="side in levels" :key="side.key" :side="side" :may-judge="mayJudge && side.its.state !== 'withheld'" @judge="$emit('judge', $event)" /></div>
      <div v-if="told.length > 0" class="sides__told"><ChanceSide v-for="side in told" :key="side.key" :side="side" :may-judge="mayJudge && side.its.state !== 'withheld'" @judge="$emit('judge', $event)" /></div>
      <div v-if="open.length > 0" class="sides__open">
        <h3>{{ word('states.nobody_said') }}</h3>
        <ul><li v-for="side in open" :key="side.key"><UiButton v-if="mayJudge" size="sm" :aria-label="word('judgeOf', { what: side.name })" @click="$emit('judge', side)">{{ side.name }}</UiButton><span v-else>{{ side.name }}</span></li></ul>
      </div>
      <p v-if="once.length > 0" class="sides__once"><span v-for="line in once" :key="line">{{ isolateFigures(line) }}</span></p>
    </div>
  </CenterRegion>
</template>

<style scoped>
.sides { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.sides__levels { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: var(--space-5) var(--space-5); }
.sides__told { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5) var(--space-6); }
.sides__levels + .sides__told, .sides__open:not(:first-child) { padding-block-start: var(--space-5); border-block-start: 1px solid var(--edge); }
.sides__open { display: grid; gap: var(--space-3); }
.sides__open h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.sides__open ul { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); }
.sides__open li > span { display: inline-block; padding: var(--space-1) var(--space-3); border: 1px dashed var(--text-3); border-radius: var(--corner-pill); }
.sides__once { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (min-width: 720px) { .sides__told { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 640px) { .sides__levels { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4); } }
</style>
