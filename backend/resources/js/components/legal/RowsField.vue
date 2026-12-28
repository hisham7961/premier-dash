<script setup>
/* The same few fields asked for as many times as there are things to describe. */
import FormFields from './FormFields.vue';
import UiButton from '../UiButton.vue';
import { openWith } from '../../lib/formFields.js';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    hint: { type: String, default: null },
    required: { type: Boolean, default: false },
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
      <FormFields :model-value="row" :fields="of" @update:model-value="change(index, $event)" />
      <button v-if="rows.length > 1" type="button" class="rows__drop" @click="rows = rows.filter((held, at) => at !== index)">
        {{ t('legal.form.removeRow', { n: formatNumber(index + 1, { locale }) }) }}
      </button>
    </div>
    <UiButton size="sm" class="rows__add" @click="rows = [...rows, openWith(of)]">{{ add }}</UiButton>
  </fieldset>
</template>

<style scoped>
.rows { display: grid; gap: var(--space-2); margin: 0; padding: 0; border: 0; min-width: 0; }
.rows__label { padding: 0 0 var(--space-2); color: var(--text-muted); }
.rows__must { color: var(--danger-text); }
.rows__hint { margin: 0; color: var(--text-subtle); }
.rows__one { display: grid; gap: var(--space-2); padding-block-end: var(--space-3); border-block-end: 1px solid var(--border); }
.rows__drop {
    justify-self: start;
    min-height: 32px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--brand-ink);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    cursor: pointer;
}
.rows__drop:hover { text-decoration: underline; }
.rows__add { justify-self: start; }
</style>
