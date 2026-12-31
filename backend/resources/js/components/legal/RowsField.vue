<script setup>
/* The same few fields asked for as many times as there are things to describe, each under its number. */
import FormFields from './FormFields.vue';
import UiButton from '../UiButton.vue';
import { openWith } from '../../lib/formFields.js';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    hint: { type: String, default: null },
    required: { type: Boolean, default: false },
    /** None is as good as one: the only row can be taken out again. */
    startsEmpty: { type: Boolean, default: false },
    /** The fields of one row, as `lib/formFields.js` describes them. */
    of: { type: Array, required: true },
    /** What the button that asks for one more says. */
    add: { type: String, required: true },
});
const rows = defineModel({ type: Array, required: true });

const { t, locale } = useI18n();
const change = (index, row) => { rows.value = rows.value.map((held, at) => (at === index ? row : held)); };
</script>

<template>
  <fieldset class="rows">
    <legend class="t-label rows__label">{{ label }}<span v-if="required" class="rows__must" aria-hidden="true"> *</span></legend>
    <p v-if="hint" class="t-body-sm rows__hint">{{ hint }}</p>
    <div v-for="(row, index) in rows" :key="index" class="rows__one">
      <p v-if="rows.length > 1 || startsEmpty" class="rows__head">
        <span class="rows__nth" aria-hidden="true">{{ formatNumber(index + 1, { locale }) }}</span>
        <button type="button" class="rows__drop" @click="rows = rows.filter((held, at) => at !== index)">{{ t('legal.form.removeRow', { n: formatNumber(index + 1, { locale }) }) }}</button>
      </p>
      <FormFields :model-value="row" :fields="of" @update:model-value="change(index, $event)" />
    </div>
    <UiButton size="sm" class="rows__add" @click="rows = [...rows, openWith(of)]">{{ add }}</UiButton>
  </fieldset>
</template>

<style scoped>
.rows { display: grid; gap: var(--space-3); margin: 0; padding: 0; border: 0; min-width: 0; }
.rows__label { padding: 0 var(--space-1) var(--space-2); color: var(--text-2); }
.rows__must { color: var(--critical); }
.rows__hint { margin: 0; padding-inline: var(--space-1); color: var(--text-3); }
.rows__one { display: grid; gap: var(--space-2); }
.rows__one + .rows__one { margin-block-start: var(--space-4); }
.rows__head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); margin: 0; font-size: var(--type-1); }
.rows__nth { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.rows__drop { min-height: 44px; padding: 0; border: 0; background: none; color: var(--text-2); font: inherit; text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; cursor: pointer; }
.rows__drop:hover { color: var(--text); text-decoration-color: currentColor; }
.rows__add { justify-self: start; }
</style>
