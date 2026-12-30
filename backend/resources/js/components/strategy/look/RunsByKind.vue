<script setup>
/*
 * Every search that was made, a row for each thing that was looked for, so that one sees what was sought how often, when last, and whether it
 * ever brought anything. A search stands as its count of finds over its day and who began it; what brought nothing is hollow.
 *
 *     <RunsByKind :runs="[{ id, to, kind, count, finds, isNone, day, about: [], state, tone }]" />
 */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { RouterLink } from 'vue-router';

const props = defineProps({ runs: { type: Array, required: true } });
const kinds = computed(() => {
    const some = new Map();
    for (const run of props.runs) some.set(run.kind, [...(some.get(run.kind) ?? []), run]);

    return [...some].map(([name, runs]) => ({ name, runs }));
});
</script>

<template>
  <dl class="sought">
    <div v-for="kind in kinds" :key="kind.name">
      <dt>{{ kind.name }}</dt>
      <dd v-for="run in kind.runs" :key="run.id" :class="{ 'is-none': run.isNone }">
        <RouterLink :to="run.to"><b>{{ isolateFigures(run.finds) }}</b><span>{{ isolateFigures(run.day) }}</span><small v-for="line in run.about" :key="line">{{ isolateFigures(line) }}</small></RouterLink>
        <StatusChip v-if="run.state" :tone="run.tone" :label="run.state" />
      </dd>
    </div>
  </dl>
</template>

<style scoped>
.sought { display: grid; gap: var(--space-2); margin: 0; container-type: inline-size; }
.sought > div { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 10rem), 1fr)); gap: var(--space-2); align-items: start; }
.sought dt { align-self: center; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.sought dd { display: grid; justify-items: start; gap: var(--space-2); margin: 0; min-block-size: 100%; padding: var(--space-3) var(--space-4); border-radius: var(--corner-small); background: color-mix(in srgb, var(--sky-hue) 24%, transparent); }
.sought .is-none { background: none; box-shadow: inset 0 0 0 1.5px var(--ring-rest); }
.sought a { display: grid; gap: var(--space-1); justify-self: stretch; color: var(--text); font-size: var(--type-1); line-height: var(--leading-body); text-decoration: none; }
.sought a:hover b, .sought a:focus-visible b { text-decoration: underline; }
.sought b { font-size: var(--type-2); font-weight: var(--weight-name); }
.sought small { font-size: var(--type-1); color: var(--text-2); }
@container (max-width: 26rem) {
    .sought > div { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .sought dt { grid-column: 1 / -1; padding-block-start: var(--space-3); }
}
</style>
