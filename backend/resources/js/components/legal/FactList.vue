<script setup>
/* What is known about one thing, a line each: a label, and what stands beside it. */
import { isolateFigures } from '../figureText.js';
import OpenableName from '../OpenableName.vue';

defineProps({
    /**
     * `{ key, label, value, to?, note?, sentence?, mono? }`. A value keeps its own direction, unless it
     * is a `sentence` of this page: one that begins with a name in the other alphabet would be
     * turned round by it. `to` is the page of what the value names, where this reader can open it
     * (`useOpenable`). A fact with no value is not drawn.
     */
    facts: { type: Array, required: true },
});

const written = ({ value, mono }) => (mono ? String(value) : isolateFigures(String(value)));
/** An address too long for its line goes on after the @, and not in the middle of a name. */
const parts = (fact) => written(fact).split(/(?<=\S@)(?=\S)/);
</script>

<template>
  <dl class="facts">
    <template v-for="fact in facts" :key="fact.key">
      <div v-if="fact.value !== null && fact.value !== undefined && fact.value !== ''" class="facts__row">
        <dt>{{ fact.label }}</dt>
        <dd>
          <template v-if="fact.sentence">{{ isolateFigures(String(fact.value)) }}</template>
          <OpenableName v-else-if="fact.to" :to="fact.to"><bdi>{{ written(fact) }}</bdi></OpenableName>
          <bdi v-else :class="{ mono: fact.mono }"><template v-for="(part, index) in parts(fact)" :key="index"><wbr v-if="index > 0" />{{ part }}</template></bdi>
          <div v-if="fact.note" class="facts__note">{{ isolateFigures(String(fact.note)) }}</div>
        </dd>
      </div>
    </template>
  </dl>
</template>

<style scoped>
.facts { display: grid; gap: 0; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.facts__row {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
    gap: var(--space-1) var(--space-3);
    padding-block: var(--space-2);
    border-block-end: 1px solid var(--border);
}
.facts__row:last-child { border-block-end: 0; }
.facts dt { color: var(--text-muted); }
.facts dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.facts a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.facts .mono { font-size: var(--type-0); }
.facts__note { font-size: var(--type-1); color: var(--text-muted); }
</style>
