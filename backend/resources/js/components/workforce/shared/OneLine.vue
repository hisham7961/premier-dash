<script setup>
/*
 * One row of this center, whatever it is of: who has it as a face, what it is called, what there is to know of it under
 * the name, and at the end what differs and the one thing that can be done.
 *
 *     <OneLine :who="order.who" :name="title" :to="order.to">
 *         <template #under><StateMark … /><span>…</span></template>
 *         <template #end><StepsDone … /></template>
 *         <template #acts><UiButton … /></template>
 *         what stands beneath it, as wide as the row
 *     </OneLine>
 *
 * The face leads because this center is made of employees: down one edge run the faces, beside them the names. `mark`
 * puts something else there, a time or a sign. Without either the name keeps the edge. It stands in `LineRows`.
 */
import OpenableName from '../../OpenableName.vue';
import WhoFace from './WhoFace.vue';
import { eachItsWay } from '../../../lib/bilingual.js';

defineProps({
    /** Whose face it is, null where nobody has it, and left out where the row is not about somebody. */
    who: { type: Object, default: undefined },
    /** The figure a colleague chose to be drawn as. */
    pictured: { type: Boolean, default: false },
    name: { type: String, default: null },
    to: { type: [String, Object], default: null },
    tag: { type: String, default: 'li' },
    size: { type: Number, default: 36 },
});
</script>

<template>
  <component :is="tag" class="one" :class="{ 'one--marked': who !== undefined || $slots.mark }">
    <span v-if="who !== undefined || $slots.mark" class="one__mark">
      <slot name="mark"><WhoFace v-if="who" :who="who" :size="size" :pictured="pictured" /><span v-else class="one__nobody" :style="{ width: `${size}px`, height: `${size}px` }" aria-hidden="true" /></slot>
    </span>
    <div class="one__main">
      <p class="one__name"><slot name="name"><OpenableName :to="to"><bdi>{{ eachItsWay(name) }}</bdi></OpenableName></slot></p>
      <div v-if="$slots.under" class="one__under"><slot name="under" /></div>
    </div>
    <div v-if="$slots.end || $slots.acts" class="one__end"><slot name="end" /><slot name="acts" /></div>
    <div v-if="$slots.default" class="one__rest"><slot /></div>
  </component>
</template>

<style scoped>
.one { display: grid; grid-template-columns: minmax(0, 1fr); align-items: center; gap: var(--space-2) var(--space-4); min-width: 0; padding-block: var(--space-3); }
.one--marked { grid-template-columns: auto minmax(0, 1fr); column-gap: var(--space-3); }
.one__mark { align-self: start; display: grid; }
.one__nobody { display: block; border: 1px dashed var(--edge); border-radius: var(--corner-pill); }
.one__main { min-width: 0; }
.one__name { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.one__name :deep(a) { color: inherit; text-decoration: none; }
.one__name :deep(a:hover) { text-decoration: underline; }
.one__under { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); min-width: 0; margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.one__under :deep(p) { margin: 0; }
.one__end { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); min-width: 0; font-size: var(--type-1); color: var(--text-2); }
.one__end:empty, .one__rest:empty { display: none; }
.one__rest { min-width: 0; grid-column: 1 / -1; }
.one--marked > :is(.one__end, .one__rest) { grid-column: 2; }
@container rows (min-width: 36rem) {
    .one { grid-template-columns: minmax(0, 1fr) auto; }
    .one--marked { grid-template-columns: auto minmax(0, 1fr) auto; }
    .one__end, .one--marked > .one__end { grid-column: -2; justify-content: flex-end; text-align: end; }
    .one--marked > .one__rest { grid-column: 2 / -1; }
}
</style>
