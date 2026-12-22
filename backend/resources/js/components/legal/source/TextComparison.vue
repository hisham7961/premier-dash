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
const TAG = { same: 'span', added: 'ins', removed: 'del' };
</script>

<template>
  <div class="compared">
    <article v-for="passage in passages" :key="passage.key" class="passage">
      <h3 class="passage__kind">{{ t(`legal.change.passage.${passage.kind}`) }}</h3>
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
.compared { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.passage { padding: 14px 16px; }
.passage + .passage, .rest { border-block-start: 1px solid var(--border); }
.passage__kind { margin: 0 0 4px; font-size: 13px; line-height: 1.6; font-weight: 600; color: var(--text-muted); }
.passage__words { margin: 0; max-width: 52rem; font-size: 15px; line-height: 2; color: var(--text); overflow-wrap: anywhere; }
.passage__words ins {
    padding: 1px 2px;
    text-decoration: underline;
    text-underline-offset: 3px;
    color: var(--positive-text);
    background: var(--positive-tint);
}
.passage__words del { padding: 1px 2px; color: var(--danger-text); background: var(--danger-tint); }
.rest { margin: 0; padding: 12px 16px; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
@media (min-width: 720px) {
    .passage { display: grid; grid-template-columns: 7rem minmax(0, 1fr); gap: 0 16px; align-items: baseline; }
    .passage__kind { margin: 0; }
}
</style>
