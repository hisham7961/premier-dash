<script setup>
/*
 * The leading piece of a paper, a letter or an agreement: the answer of the page, large, what makes it so beside it, and under
 * both a drawing. It takes the `grips` of `Gripping`.
 *
 *     <AnswerLead :label="…" :metric="…" kind="count" :grips="grips">
 *         <template #answer>…</template>      right under the answer: the day, the reason, what may be done
 *         <template #facts>…</template>       beside it
 *         <LifeSpan … />
 *     </AnswerLead>
 */
import { computed } from 'vue';
import FigureText from '../ui/FigureText.vue';
import { isolateFigures } from '../figureText.js';
import Tile from '../layout/Tile.vue';

const props = defineProps({
    label: { type: String, required: true },
    metric: { type: Object, default: null },
    kind: { type: String, default: 'count' },
    /** Words, where the answer is no figure. */
    statement: { type: String, default: null },
    /** The words are a day or a number: set as large as a figure. */
    large: { type: Boolean, default: false },
    /** One sentence under the words, and others that qualify them. */
    why: { type: String, default: null },
    notes: { type: Array, default: () => [] },
    grips: { type: Object, default: undefined },
    rank: { type: String, default: 'lead' },
    hue: { type: String, default: null },
});
const isWords = computed(() => props.statement !== null && !props.large);
</script>

<template>
  <Tile :title="label" :rank="hue ? null : rank" :hue="hue" :wide="12" :grips="grips">
    <template v-if="$slots.acts" #acts><slot name="acts" /></template>
    <div class="lead">
      <div class="lead__answer">
        <p v-if="statement !== null || metric" class="lead__value big" :class="{ 'lead__value--words': isWords }">
          <bdi v-if="statement !== null">{{ statement }}</bdi>
          <FigureText v-else :metric="metric" :kind="kind" reason />
        </p>
        <p v-if="why" class="lead__why"><bdi>{{ isolateFigures(why) }}</bdi></p>
        <p v-for="note in notes" :key="note" class="lead__note">{{ isolateFigures(note) }}</p>
        <slot name="answer" />
      </div>
      <div v-if="$slots.facts" class="lead__facts"><slot name="facts" /></div>
    </div>
    <div v-if="$slots.default" class="lead__drawing"><slot /></div>
  </Tile>
</template>

<style scoped>
.lead { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-4) var(--space-7); }
.lead__answer { flex: 0 1 auto; max-width: 100%; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.lead__facts { flex: 1 1 18rem; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.lead__value { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
[dir='rtl'] .lead__value { line-height: var(--leading-head); }
.lead__value--words { max-width: 28ch; font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); }
.lead__why, .lead__note { margin: var(--space-2) 0 0; max-width: 44rem; }
.lead__why { font-size: var(--type-2); }
.lead__note { color: var(--text-3); }
.lead__drawing { margin-block-start: auto; padding-block-start: var(--space-5); }
@media (max-width: 640px) { .lead__value--words { font-size: var(--type-4); } }
</style>
