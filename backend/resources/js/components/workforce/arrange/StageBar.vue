<script setup>
/* The tools over the picture: back and forward, how it is drawn, a look at it by day, in the evening and from outside. */
import { computed } from 'vue';
import IconAct from './IconAct.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    as: { type: String, required: true },
    /** This device can draw the model. */
    canDraw: { type: Boolean, default: true },
    wide: { type: Boolean, default: true },
    ready: { type: Boolean, default: false },
    /** `{ undo, redo }`: how many steps lead back and forward. */
    steps: { type: Object, required: true },
});
const look = defineModel('look', { type: String, required: true });
const snap = defineModel('snap', { type: Boolean, required: true });
const whole = defineModel('whole', { type: Boolean, required: true });
defineEmits(['as', 'undo', 'redo', 'nearer', 'turn', 'home']);

const { t } = useI18n();
const word = (key) => t(`workforce.arrange.stage.${key}`);
const isModel = computed(() => props.as === 'model');
const looks = computed(() => ['arrange', ...(isModel.value ? ['day', 'evening', 'outside'] : ['day'])].filter((value) => props.wide || value !== 'arrange').map((value) => ({ value, label: word(!isModel.value && value === 'day' ? 'only' : `look.${value}`) })));
const isLooking = computed(() => look.value !== 'arrange');
</script>

<template>
  <div class="bar" role="toolbar" :aria-label="word('bar')">
    <SegmentedTabs v-if="canDraw" :model-value="as" :options="['model', 'plan'].map((value) => ({ value, label: word(`as.${value}`) }))" :aria-label="word('asTitle')" @update:model-value="(to) => $emit('as', to)" />
    <SegmentedTabs v-if="wide || looks.length > 1" :model-value="wide || isLooking ? look : 'day'" :options="looks" :aria-label="word('lookTitle')" @update:model-value="(to) => { look = to; }" />
    <span class="bar__space" />
    <span v-if="wide" class="bar__group">
      <IconAct name="undo" :label="word('undo')" shortcut="Ctrl Z" :disabled="!ready || isLooking || steps.undo === 0" @click="$emit('undo')" />
      <IconAct name="redo" :label="word('redo')" shortcut="Ctrl Shift Z" :disabled="!ready || isLooking || steps.redo === 0" @click="$emit('redo')" />
      <IconAct name="magnet" :label="word('snap')" shortcut="Alt" :pressed="snap" :disabled="!ready" @click="snap = !snap" />
    </span>
    <span v-if="isModel" class="bar__group">
      <IconAct name="minus" :label="word('further')" :disabled="!ready" @click="$emit('nearer', -1)" />
      <IconAct name="plus" :label="word('nearer')" :disabled="!ready" @click="$emit('nearer', 1)" />
      <IconAct name="turn" :label="word('around')" :disabled="!ready" @click="$emit('turn', 45)" />
      <IconAct name="floors" :label="word('home')" :disabled="!ready" @click="$emit('home')" />
    </span>
    <IconAct :name="whole ? 'shrink' : 'expand'" :label="word(whole ? 'smaller' : 'larger')" :pressed="whole" @click="whole = !whole" />
  </div>
</template>

<style scoped>
.bar { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); pointer-events: none; }
.bar > * { pointer-events: auto; }
.bar__space { flex: 1; }
/* Each group is a piece of glass of its own over the picture. */
.bar > :deep(.seg), .bar__group, .bar > :deep(.tool) { background: var(--hq-glass); box-shadow: inset 0 0 0 1px var(--hq-glass-rim), var(--hq-glass-shade); }
.bar__group { display: flex; padding: var(--space-1); border-radius: var(--corner-pill); }
.bar > :deep(.tool) { width: 42px; height: 42px; }
.bar > :deep(.tool:hover:not(:disabled)), .bar > :deep(.tool[aria-pressed='true']) { color: var(--hq-on-chosen); background: var(--hq-chosen); }
@media (max-width: 999px) {
    .bar { justify-content: space-between; gap: var(--space-2); }
    .bar__space { display: none; }
    .bar > :deep(.seg), .bar__group, .bar > :deep(.tool) { background: var(--hq-card); box-shadow: none; }
}
</style>
