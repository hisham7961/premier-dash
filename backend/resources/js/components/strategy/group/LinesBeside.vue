<script setup>
/*
 * Lines over several companies, one column for each: a figure and its bar on the scale of the line. Lines of one matter stand under its name and
 * take its hue. In a hand every line stands by itself and names whose each figure is.
 *
 *     <LinesBeside :columns="[{ key, name, to, note }]" :groups="[{ key, name, hue, lines: [{ key, label, note }] }]" :caption="…" :share="(line, column) => 0 to 100 or null">
 *         <template #cell="{ line, column }">…</template>
 *     </LinesBeside>
 */
import { computed } from 'vue';
import CompareTable from '../CompareTable.vue';

const props = defineProps({
    columns: { type: Array, required: true },
    groups: { type: Array, required: true },
    /** What is compared, for whoever hears the table. */
    caption: { type: String, required: true },
    share: { type: Function, default: () => null },
});
const lines = computed(() => props.groups.flatMap((group) => group.lines.map((line) => ({ ...line, group: group.name ?? null, hue: group.hue }))));
</script>

<template>
  <CompareTable class="lines" :things="columns" :lines="lines" :caption="caption">
    <template v-for="line in lines" :key="line.key" #[`cell-${line.key}`]="{ thing }">
      <div class="lines__says" :class="`hue-${line.hue}`">
        <slot name="cell" :line="line" :column="thing" />
        <i v-if="share(line, thing)" class="lines__bar" aria-hidden="true"><span :style="{ inlineSize: `${share(line, thing)}%` }" /></i>
      </div>
    </template>
  </CompareTable>
</template>

<style scoped>
.lines { --box-ground: transparent; --box-inset: 0; }
.lines__says { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-1); min-width: 0; }
.lines__bar { display: block; block-size: 12px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--ring-rest) 55%, transparent); overflow: hidden; }
.lines__bar span { display: block; min-inline-size: 6px; block-size: 100%; border-radius: var(--corner-pill); background: linear-gradient(to right, var(--hue-deep), var(--hue)); }
[dir='rtl'] .lines__bar span { background: linear-gradient(to left, var(--hue-deep), var(--hue)); }
</style>
