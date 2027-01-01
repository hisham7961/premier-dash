<script setup>
/*
 * One of a few where a word alone does not say enough: each a piece with its name, what follows from it, and a picture of it in the slot
 * `picture`. The arrows go from one to the next, as in any group of which one stands.
 *
 *     <ChoiceCards v-model="theme" :legend="…" :options="[{ value, label, body? }]"><template #picture="{ option }">…</template></ChoiceCards>
 */
import { ref, useId } from 'vue';
import UiIcon from '../UiIcon.vue';
import { useAskedFor } from '../../composables/useAskedFor.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    legend: { type: String, required: true },
    options: { type: Array, required: true },
    /** The heading above says the legend already: it is then only read aloud. */
    quiet: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    modelValue: { type: [String, Number, Boolean], default: null },
});
defineEmits(['update:modelValue']);
const name = useId();
const { t } = useI18n();
const group = ref(null);
/** Asked for by the dialog around it, until one is chosen. */
const { isAsked } = useAskedFor(group, () => props.required, () => props.modelValue === null || props.modelValue === '');
</script>

<template>
  <fieldset ref="group" class="cards" @change="isAsked = false">
    <legend :class="quiet ? 'sr-only' : 'cards__legend'">{{ legend }}<span v-if="required" aria-hidden="true" class="cards__required"> *</span></legend>
    <label v-for="option in options" :key="option.value" class="card" :class="{ 'card--off': option.disabled }">
      <span v-if="$slots.picture" class="card__picture"><slot name="picture" :option="option" /></span>
      <!-- Beside its words and not around them: what names a choice is what its label holds outside it. -->
      <input type="radio" :name="name" :value="option.value" :checked="modelValue === option.value" :disabled="option.disabled" @change="$emit('update:modelValue', option.value)" />
      <span class="card__words"><span class="card__name">{{ option.label }}</span><span v-if="option.body" class="card__body">{{ option.body }}</span></span>
    </label>
    <p v-if="isAsked" class="cards__needed" role="alert"><UiIcon name="alert" :size="15" /><span>{{ t('legal.compliance.form.needed') }}</span></p>
  </fieldset>
</template>

<style scoped>
.cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, var(--card, 136px)), 1fr)); gap: var(--space-3); min-width: 0; margin: 0; padding: 0; border: 0; }
.cards__legend { padding: 0 var(--space-1); margin-block-end: var(--space-2); color: var(--text-2); font-size: var(--type-1); font-weight: var(--weight-word); }
.cards__needed { grid-column: 1 / -1; display: flex; align-items: flex-start; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--danger-text); }
.cards__required { color: var(--critical); }
.card { display: grid; grid-template-columns: auto minmax(0, 1fr); align-content: start; align-items: start; gap: var(--space-3); padding: var(--space-3); border-radius: var(--corner-inner); background: var(--well); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--edge) 45%, transparent); cursor: pointer; transition: background-color var(--time-quick) var(--spring), box-shadow var(--time-quick) var(--spring); }
.card:hover:not(.card--off) { background: var(--well-lit); }
.card:has(:checked) { background: var(--control-lit); box-shadow: inset 0 0 0 2px var(--bone); }
.card:has(:focus-visible) { outline: 2px solid var(--text); outline-offset: 3px; }
.card :focus-visible { outline: none; }
.card--off { background: var(--shut); box-shadow: inset 0 0 0 1px var(--line); color: var(--on-shut); cursor: not-allowed; }
.card--off .card__body { color: inherit; }
.card--off .card__picture { opacity: 0.6; }
.card__picture { grid-column: 1 / -1; display: block; overflow: hidden; border-radius: var(--space-3); }
.card > input { position: relative; inset-inline-start: var(--space-1); }
.card__words { display: grid; gap: var(--space-1); min-width: 0; padding-inline: var(--space-1); }
.card__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.card__body { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
</style>
