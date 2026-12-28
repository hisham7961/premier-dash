<script setup>
/*
 * The way through a long form: its steps on one line of water, which of them are filled, where one is, and what is still missing in each.
 *
 *     <FormSteps v-model="at" :label="…" :steps="[{ key, label, missing: 2 }]" :say-missing="(n) => …" :say-whole="…" />
 *
 * A step with `missing: 0` is whole, one with a number says how much it wants, and one without says nothing yet. Any step can be gone to.
 */
import UiIcon from '../UiIcon.vue';

defineProps({
    label: { type: String, required: true },
    steps: { type: Array, required: true },
    sayMissing: { type: Function, required: true },
    sayWhole: { type: String, required: true },
    modelValue: { type: String, required: true },
});
defineEmits(['update:modelValue']);
</script>

<template>
  <nav :aria-label="label">
    <ol class="steps">
      <li v-for="(step, i) in steps" :key="step.key" class="steps__one" :class="{ 'steps__one--whole': step.missing === 0, 'steps__one--wants': step.missing > 0 }">
        <button type="button" class="steps__go" :aria-current="modelValue === step.key ? 'step' : null" @click="$emit('update:modelValue', step.key)">
          <span class="steps__bead"><UiIcon v-if="step.missing === 0" name="check" :size="17" /><template v-else>{{ i + 1 }}</template></span>
          <span class="steps__words"><span class="steps__name">{{ step.label }}</span><span v-if="step.missing !== undefined" class="steps__said">{{ step.missing === 0 ? sayWhole : sayMissing(step.missing) }}</span></span>
        </button>
      </li>
    </ol>
  </nav>
</template>

<style scoped>
.steps { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); margin: 0; padding: 0; list-style: none; }
.steps__one { position: relative; min-width: 0; }
.steps__one + .steps__one::before { content: ''; position: absolute; inset-block-start: 19px; inset-inline: calc(-100% + 44px) calc(100% + 6px); block-size: 3px; border-radius: var(--corner-pill); background: var(--body); }
.steps__one--whole + .steps__one::before { background: linear-gradient(90deg, var(--teal-b), var(--aqua-b)); }
.steps__go { display: grid; gap: var(--space-2); justify-items: start; inline-size: 100%; padding: 0 var(--space-2) 0 0; border: 0; border-radius: var(--corner-inner); background: none; color: var(--text-2); font: inherit; text-align: start; cursor: pointer; }
html[dir='rtl'] .steps__go { padding: 0 0 0 var(--space-2); }
.steps__bead { display: grid; place-items: center; inline-size: 40px; block-size: 40px; border-radius: var(--corner-pill); background: var(--control); color: var(--text); font-size: var(--type-2); font-weight: var(--weight-name); transition: background-color var(--time-base) var(--spring); }
.steps__one--whole .steps__bead { background: linear-gradient(150deg, var(--teal-from, var(--teal-a)), var(--teal-to, var(--teal-b))); color: var(--teal-on, #00201b); }
[aria-current='step'] .steps__bead { background: var(--bone); color: var(--on-bone); }
.steps__words { display: grid; min-width: 0; }
.steps__name { font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); }
[aria-current='step'] .steps__name { color: var(--text); }
.steps__said { color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.steps__one--wants .steps__said { color: var(--watch); }
@media (max-width: 640px) {
    .steps { grid-auto-flow: row; gap: var(--space-4); }
    .steps__go { grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: var(--space-3); }
    .steps__one + .steps__one::before { inset-block: calc(-1 * var(--space-4)) auto; inset-inline: 18px auto; inline-size: 3px; block-size: var(--space-4); }
}
</style>
