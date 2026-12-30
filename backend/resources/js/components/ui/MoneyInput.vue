<script setup>
/*
 * An amount and the currency it is in: one hollow, for neither says anything without the other. The amount stands where figures
 * stand, in digits of either keyboard, and the currency beside it is chosen where there is a list, and typed where there is none.
 *
 *     <MoneyInput :id v-model="amount" v-model:currency="code" :says="t('legal.frame.currency')" :currencies="[{ value, label }]" />
 */
import UiInput from '../UiInput.vue';
import UiSelect from '../UiSelect.vue';

defineProps({
    id: { type: String, default: null },
    /** What the second box is called when it is read aloud. */
    says: { type: String, required: true },
    currencies: { type: Array, default: null },
    invalid: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});
const amount = defineModel({ type: [String, Number], default: '' });
const currency = defineModel('currency', { type: String, default: '' });
</script>

<template>
  <div class="money" :class="{ 'money--wrong': invalid, 'money--off': disabled }">
    <UiInput :id="id" v-model="amount" class="money__amount" inputmode="decimal" numeric :invalid="invalid" :disabled="disabled" />
    <UiSelect v-if="currencies" v-model="currency" class="money__code" :options="currencies" :aria-label="says" :disabled="disabled" />
    <UiInput v-else v-model="currency" class="money__code" dir="ltr" maxlength="3" :aria-label="says" :disabled="disabled" />
  </div>
</template>

<style scoped>
.money { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1); padding-inline-end: var(--space-1); border: 1px solid var(--well-rim); border-radius: var(--corner-inner); background: var(--well); box-shadow: var(--well-shade); transition: border-color var(--time-quick) var(--spring), box-shadow var(--time-quick) var(--spring); }
.money:focus-within { border-color: var(--reached); box-shadow: var(--halo); }
.money--wrong { border-color: var(--critical); }
.money > .money__amount, .money > .money__code { border: 0; outline: 0; background-color: transparent; box-shadow: none; }
/* The amount keeps the room for its figures: where there is none beside it, the currency goes under it. */
.money > .money__amount { flex: 1 1 7.5rem; min-inline-size: 0; font-weight: var(--weight-figure); }
.money > .money__code { flex: 0 1 5.5rem; inline-size: 5.5rem; min-block-size: 36px; border-radius: var(--corner-small); background-color: var(--control); font-weight: var(--weight-word); text-align: center; }
.money > .money__code:focus-visible { background-color: var(--control-lit); }
</style>
