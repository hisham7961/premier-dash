<script setup>
/*
 * How much of a dashboard a part takes, pressed as a shape: four columns by three rows, and the cell that is pressed is its far
 * corner. What is taken is filled.
 */
import { ref } from 'vue';
import { formatFacts } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

defineProps({ width: { type: Number, required: true }, height: { type: Number, required: true }, columns: { type: Number, default: 4 }, rows: { type: Number, default: 3 }, label: { type: String, required: true } });
const emit = defineEmits(['choose']);
const { tn, locale } = useI18n();
const near = ref(null);
const words = (w, h) => formatFacts([tn('builder.columns', w, { n: w }), tn('builder.rows', h, { n: h })], locale.value);
</script>

<template>
  <div class="size" role="group" :aria-label="label">
    <div class="size__cells" :style="{ '--of': columns }" @pointerleave="near = null">
      <template v-for="h in rows" :key="h">
        <button
          v-for="w in columns" :key="`${w}x${h}`" type="button" class="size__cell" :class="{ 'is-in': w <= width && h <= height, 'is-near': near && w <= near[0] && h <= near[1] }"
          :aria-label="words(w, h)" :aria-pressed="w === width && h === height ? 'true' : 'false'" @pointerenter="near = [w, h]" @click="emit('choose', { width: w, height: h })"
        />
      </template>
    </div>
    <p>{{ words(near?.[0] ?? width, near?.[1] ?? height) }}</p>
  </div>
</template>

<style scoped>
.size { display: grid; gap: var(--space-2); }
.size__cells { display: grid; grid-template-columns: repeat(var(--of), minmax(0, 1fr)); gap: var(--space-1); }
.size__cell { block-size: 36px; padding: 0; border: 0; border-radius: var(--corner-mark); background: var(--rest); cursor: pointer; }
.size__cell.is-near { background: var(--rest-lit); }
.size__cell.is-in { background: var(--violet-hue); }
.size p { margin: 0; font-size: var(--type-1); color: var(--text-2); }
</style>
