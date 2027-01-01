<script setup>
/*
 * Two copies of one text, place by place: what was taken out and what was put in.
 *
 * Struck out and underlined as well as coloured, and said in words to somebody who listens. The law
 * keeps its own direction: an English article inside an Arabic page still reads left to right.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ passages: [{ kind, label, before, after, parts }], same, shortened }`. */
    comparison: { type: Object, required: true },
    /** It leads its page: where what differs is a sentence or two it is written as large as an answer. */
    leads: { type: Boolean, default: false },
});

const { t, tn } = useI18n();

/** A place that is new, or gone, is one run of words. */
const passages = computed(() => props.comparison.passages.map((passage, at) => ({
    key: at,
    kind: passage.kind,
    label: passage.label,
    parts: passage.parts.length > 0
        ? passage.parts
        : [passage.kind === 'removed' ? { do: 'removed', words: passage.before } : { do: 'added', words: passage.after }],
})));
const letters = computed(() => passages.value.flatMap(({ parts }) => parts).reduce((sum, { words }) => sum + (words?.length ?? 0), 0));
const size = computed(() => (!props.leads ? null : letters.value <= 140 ? 'large' : letters.value <= 280 ? 'wide' : 'leads'));
/** Of one kind all of them: whoever leads with them has said it over them, and only somebody who listens hears it again. */
const isOneKind = computed(() => props.leads && passages.value.every(({ kind }) => kind === passages.value[0].kind));
const TAG = { same: 'span', added: 'ins', removed: 'del' };
</script>

<template>
  <div class="compared" :class="[size && `compared--${size}`, { 'compared--even': isOneKind }]">
    <article v-for="passage in passages" :key="passage.key" class="passage">
      <h3 class="passage__kind" :class="{ 'sr-only': isOneKind }">{{ t(`legal.change.passage.${passage.kind}`) }}</h3>
      <p class="passage__words" dir="auto">
        <template v-for="(part, at) in passage.parts" :key="at">
          <component :is="TAG[part.do]"><bdi v-if="part.do !== 'same'" class="sr-only">{{ t(`legal.change.${part.do === 'added' ? 'wordsIn' : 'wordsOut'}`) }}&nbsp;</bdi>{{ part.words }}</component>{{ ' ' }}
        </template>
      </p>
    </article>
    <p v-if="comparison.shortened" class="rest">{{ t('legal.change.shortened') }}</p>
    <p v-else-if="comparison.same > 0" class="rest">{{ isolateFigures(tn('legal.change.same', comparison.same)) }}</p>
  </div>
</template>

<style scoped>
/* A paper on the ground it is given: room holds the passages apart, what came in is marked and what went out is struck. */
.compared { display: grid; gap: var(--space-4); }
.passage__kind { margin: 0 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text-2); }
.passage__words { margin: 0; max-width: 52rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.passage__words ins { padding: var(--space-1) var(--space-1); font-weight: var(--weight-name); text-decoration: underline; text-decoration-color: var(--sky); text-decoration-thickness: 2px; text-underline-offset: 4px; color: var(--text); background: color-mix(in srgb, var(--sky) 20%, transparent); border-radius: var(--corner-mark); }
.passage__words del { color: var(--text-3); text-decoration: line-through; text-decoration-color: var(--coral); text-decoration-thickness: 2px; }
.rest { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (min-width: 720px) {
    .passage { display: grid; grid-template-columns: 6rem minmax(0, 1fr); gap: 0 var(--space-4); align-items: baseline; }
    .passage__kind { margin: 0; }
    .compared--even .passage { display: block; }
}
.compared--leads .passage__words { font-size: var(--type-3); }
.compared--large { gap: var(--space-5); }
.compared:is(.compared--wide, .compared--large) .passage__words { font-size: var(--type-4); }
@media (min-width: 1080px) { .compared.compared--large .passage__words { font-size: var(--type-5); } }
</style>
