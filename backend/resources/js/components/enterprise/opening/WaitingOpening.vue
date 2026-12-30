<script setup>
/*
 * What stands here until the answer of a view does, in the shape of the answer: the piece that leads, what grips into it, one or two
 * blocks, and the rows under them; `pair` where two pieces and the rows are all that comes. The first reading of a large business takes seconds; where it takes longer than usual it says so.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';
import Gripping from '../../layout/Gripping.vue';
import InBar from '../../frame/InBar.vue';
import Tile from '../../layout/Tile.vue';
import { useFillsDown } from '../../../composables/useFillsDown.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    pair: Boolean,
    /** The state of the answer will stand in the command bar: its place there is kept as well. */
    state: Boolean,
});
const host = ref(null);
useFillsDown(host);
const PATIENCE = 6000;
const { t } = useI18n();
const isSlow = ref(false);
let timer = null;
onMounted(() => { timer = setTimeout(() => { isSlow.value = true; }, PATIENCE); });
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
  <div ref="host" class="waiting">
    <InBar v-if="state" place="state" coming />
    <p class="sr-only">{{ t('states.loading') }}</p>
    <Gripping form="step" :class="{ 'waiting--pair': pair }" :wide="7" :rows="[216, 196]" aria-hidden="true">
      <template #lead="{ grips }"><Tile rank="lead" title="" :wide="12" :grips="grips" loading class="waiting__lead" /></template>
      <template #beside="{ grips }"><Tile title="" :wide="12" :grips="grips" loading /></template>
      <template v-if="!pair"><Tile title="" loading /><Tile title="" loading /></template>
    </Gripping>
    <p class="waiting__word" role="status">{{ isSlow ? t('enterprise.ground.slow') : '' }}</p>
    <Tile title="" :wide="12" loading aria-hidden="true" />
  </div>
</template>

<style scoped>
/* Two pieces and no third: the one beside stands as tall as the one it grips into. */
.waiting--pair.is-gripping :deep(> .gripping__beside) { grid-row: 1 / 3; }
/* A column and not a grid: a tile by itself would ask for its twelve columns here. */
.waiting { display: flex; flex-direction: column; gap: var(--space-2); }
.waiting__word { margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.waiting__word:empty { display: none; }
.waiting__lead { min-block-size: 340px; }
@media (max-width: 640px) { .waiting__lead { min-block-size: 220px; } }
</style>
