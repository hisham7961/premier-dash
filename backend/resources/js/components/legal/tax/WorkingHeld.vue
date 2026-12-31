<script setup>
/*
 * A working that comes to nothing yet, because some of its lines have no figure: each line is as wide as what it was charged on, solid where
 * its amount is known and hatched where it is not, and what holds the total up stands under them by name. Lines without a base are of one width.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isAvailable } from '../../../lib/metric.js';
import { heldBy } from '../../../lib/taxWorking.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ working: { type: Object, required: true } });

const { locale } = useI18n();
const lines = computed(() => heldBy(props.working));
const open = computed(() => lines.value.filter(({ isOpen }) => isOpen));
/** So many can be named under the drawing. All of them stand in the paper below, before the others. */
const NAMED = 3;
</script>

<template>
  <div class="held">
    <div class="held__lines" aria-hidden="true"><Stretch v-for="line in lines" :key="line.key" :look="line.isOpen ? 'open' : 'full'" :hue="line.isOpen ? 'amber' : 'sky'" :round="8" :style="{ flex: `${line.size} 1 0` }" /></div>
    <ul class="held__open">
      <li v-for="line in open.slice(0, NAMED)" :key="line.key"><Stretch class="held__sign" look="open" hue="amber" :round="4" /><span>{{ isolateFigures(inLocale(line, 'label', locale)) }}</span> <b v-if="isAvailable(line.base)"><FigureText :metric="line.base" /></b></li>
    </ul>
  </div>
</template>

<style scoped>
.held { display: grid; gap: var(--space-4); min-width: 0; }
.held__lines { display: flex; gap: var(--space-1); block-size: 84px; }
.held__lines .stretch { min-inline-size: 5px; block-size: 100%; }
.held__open { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); }
.held__open li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); min-width: 0; }
.held__open .held__sign { flex: none; align-self: start; margin-block-start: var(--space-1); inline-size: 12px; block-size: 12px; }
.held__open span { flex: 1 1 12rem; min-width: 0; }
.held__open b { margin-inline-start: auto; font-weight: var(--weight-figure); white-space: nowrap; }
</style>
