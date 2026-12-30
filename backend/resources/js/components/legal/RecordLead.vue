<script setup>
/*
 * The first piece of a record that is read for one answer: its name, whose it is, the answer, large, what makes it so beside it, and its
 * one drawing under them. What wants somebody stands in the corner, on lime where they have to act.
 *
 *     <LegalPage :title="subject" :record="t('…')" :under="…"> <template #actions>…</template>
 *         <RecordLead :label="…" :metric="…" kind="count" :standing-title="t('legal.folder.nextStep')" stands-in="lime">
 *             <template #answer>…</template>      right under the answer: the reason, what may be done
 *             <template #facts>…</template>       beside it
 *             <LifeSpan … />                      its days, or its way
 *             <template #standing>…</template>    the corner
 *         </RecordLead>
 *     </LegalPage>
 *
 * The page gives it the name, the kind and the acts (`record.head`), and leaves its own head away while this one stands.
 */
import { computed, inject, onScopeDispose, ref, watch } from 'vue';
import FigureText from '../ui/FigureText.vue';
import RecordHead from '../layout/RecordHead.vue';
import { isolateFigures } from '../figureText.js';

const props = defineProps({
    label: { type: String, default: null },
    metric: { type: Object, default: null },
    kind: { type: String, default: 'count' },
    /** Words, where the answer is no figure. */
    statement: { type: String, default: null },
    /** The words are a day or a number: set as large as a figure. */
    large: { type: Boolean, default: false },
    /** One sentence under the answer, and others that qualify it. */
    why: { type: String, default: null },
    notes: { type: Array, default: () => [] },
    /** What the corner is called. */
    standingTitle: { type: String, default: null },
    /** The colour of the corner: `lime` where somebody has to act. */
    standsIn: { type: String, default: null },
    /** The corner stands beside the name, because what lies under them is as wide as the page. */
    standsHigh: { type: Boolean, default: false },
});

const head = inject('record.head');
onScopeDispose(head.take());

/* The corner is as tall as what stands in it, with its own padding and the gap to the head. */
const LEAST = 134;
const corner = ref(null);
const stands = ref(LEAST);
let measuring = null;
watch(corner, (element) => {
    measuring?.disconnect();
    if (!element || typeof ResizeObserver === 'undefined') return;
    measuring = new ResizeObserver(() => { stands.value = Math.max(LEAST, Math.ceil(element.offsetHeight) + 42); });
    measuring.observe(element);
}, { flush: 'post' });
onScopeDispose(() => measuring?.disconnect());

const isWords = computed(() => props.statement !== null && !props.large);
</script>

<template>
  <RecordHead class="reclead" :kind="head.kind" :name="head.name" :under="head.under" :figure-label="label" :stands="stands" :stands-in="standsIn" :stands-high="standsHigh">
    <template v-if="head.acts" #acts><component :is="head.acts" /></template>
    <template v-if="statement !== null || metric" #figure>
      <bdi v-if="statement !== null" :class="{ words: isWords }">{{ statement }}</bdi>
      <FigureText v-else :metric="metric" :kind="kind" reason />
    </template>
    <template v-if="why || notes.length > 0 || $slots.answer || $slots.facts" #beside>
      <div v-if="why || notes.length > 0 || $slots.answer" class="reclead__part">
        <p v-if="why" class="reclead__why"><bdi>{{ isolateFigures(why) }}</bdi></p>
        <p v-for="note in notes" :key="note" class="reclead__note">{{ isolateFigures(note) }}</p>
        <slot name="answer" />
      </div>
      <div v-if="$slots.facts" class="reclead__part"><slot name="facts" /></div>
    </template>
    <template v-if="$slots.default" #course><slot /></template>
    <template v-if="$slots.standing" #standing>
      <div ref="corner" class="reclead__corner">
        <h2 v-if="standingTitle" class="reclead__stands">{{ standingTitle }}</h2>
        <slot name="standing" />
      </div>
    </template>
  </RecordHead>
</template>

<style scoped>
.reclead { --fact: 7.5rem; }
/* Large words carry their marks high: they begin clear of the line over them. */
.words { display: block; padding-block-start: var(--space-3); white-space: normal; font-size: var(--type-5); line-height: var(--leading-head); }
.reclead__part { flex: 1 1 14rem; min-width: 0; max-inline-size: 44rem; font-size: var(--type-1); line-height: var(--leading-body); }
.reclead__part:empty { display: none; }
.reclead__why, .reclead__note { margin: 0; }
.reclead__why { font-size: var(--type-2); }
.reclead__note { color: var(--text-3); }
.reclead__corner { display: flow-root; }
/* On a phone the answer comes before what may be done with the record. */
@media (max-width: 640px) { .reclead :deep(.rec__top) { display: contents; } .reclead :deep(.rec__acts) { order: 1; justify-content: flex-start; } }
.reclead__stands { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); }
</style>
