<script setup>
/*
 * Where a document stands, in the steps it actually has: ordered, invoiced, delivered — each one a word the server
 * said, with a mark that says whether it is done, part done or not begun.
 *
 *     <Progression :label="t('record.standing')" :steps="[{ key: 'ordered', label, at: 'done' }, …]" />
 *
 * Not a bar: a bar would have to say what share of the way is behind, and nobody measured that. The mark is filled,
 * half filled or open, and the word beside it says the same thing, so colour alone never carries it.
 *
 * `at`: `done`, `part`, `none`, or `off` for a step this document does not have.
 */
defineProps({
    label: { type: String, required: true },
    /** `[{ key, label, at }]` in the order they happen. */
    steps: { type: Array, required: true },
});
</script>

<template>
  <ol class="walk" :aria-label="label">
    <li v-for="step in steps" :key="step.key" class="walk__step" :class="`walk__step--${step.at}`">
      <span class="walk__mark" aria-hidden="true" />
      <span class="walk__word">{{ step.label }}</span>
    </li>
  </ol>
</template>

<style scoped>
.walk { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; }
.walk__step { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-3); }
.walk__mark { inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1px var(--text-3); }
.walk__step--done { color: var(--text); }
.walk__step--done .walk__mark { background: var(--teal-hue); box-shadow: none; }
/* Where it stands now is the one read first. */
.walk__step--part { color: var(--text); font-weight: var(--weight-name); }
/* Half filled, the way the page runs: what is behind is on the side the reading begins. */
.walk__step--part .walk__mark { background: linear-gradient(to left, transparent 50%, var(--text) 50%); box-shadow: inset 0 0 0 1px var(--text-3); }
html:not([dir='rtl']) .walk__step--part .walk__mark { background: linear-gradient(to right, var(--text) 50%, transparent 50%); }
.walk__step--off { color: var(--on-shut); }
.walk__step--off .walk__mark { box-shadow: inset 0 0 0 1px var(--line); }
</style>
