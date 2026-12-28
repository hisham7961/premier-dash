<script setup>
/*
 * A code by digits: one box for the keyboard, the clipboard and the phone that offers it by itself, and over it a cell for each digit.
 * The cells only show; what is typed, selected and read aloud is the one box.
 *
 *     <CodeInput id="code" v-model="code" :length="6" @full="send" />
 */
import { ref } from 'vue';
import { useFieldLabel } from '../../composables/useFieldLabel.js';
import { inLatinDigits } from '../../lib/digits.js';

const props = defineProps({
    id: { type: String, default: null },
    length: { type: Number, default: 6 },
    invalid: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['full']);
const code = defineModel({ type: String, default: '' });
const label = useFieldLabel();
const inHand = ref(false);

function type(event) {
    const digits = inLatinDigits(event.target.value).replace(/\D/g, '').slice(0, props.length);
    const wasFull = code.value.length === props.length;
    event.target.value = digits;
    code.value = digits;
    if (digits.length === props.length && !wasFull) emit('full');
}
</script>

<template>
  <div class="code" :class="{ 'code--wrong': invalid, 'code--off': disabled }" dir="ltr" :style="{ '--of': length }">
    <span v-for="n in length" :key="n" class="code__cell" :class="{ 'code__cell--now': inHand && n - 1 === Math.min(code.length, length - 1), 'code__cell--full': code[n - 1] }" aria-hidden="true">{{ code[n - 1] ?? '' }}</span>
    <input
      :id="id" class="code__box" type="text" inputmode="numeric" autocomplete="one-time-code" :maxlength="length + 4" :value="code" :disabled="disabled"
      :aria-labelledby="$attrs['aria-label'] ? null : label" :aria-invalid="invalid ? 'true' : 'false'" @input="type" @focus="inHand = true" @blur="inHand = false"
    />
  </div>
</template>

<style scoped>
.code { position: relative; display: grid; grid-template-columns: repeat(var(--of), minmax(0, 1fr)); gap: clamp(3px, 2cqi, var(--space-2)); container-type: inline-size; min-inline-size: 13rem; }
.code__cell { display: grid; place-items: center; min-block-size: clamp(46px, 17cqi, 62px); border: 1px solid var(--well-rim); border-radius: clamp(10px, 4cqi, var(--space-4)); background: var(--well); box-shadow: var(--well-shade); font-size: clamp(var(--type-3), 9cqi, var(--type-5)); font-weight: var(--weight-figure); transition: border-color var(--time-quick) var(--spring), background-color var(--time-quick) var(--spring); }
.code__cell--full { background: var(--control-lit); }
.code__cell--now { border-color: var(--reached); outline: 1px solid var(--reached); box-shadow: var(--halo); }
.code--wrong .code__cell { border-color: var(--critical); }
.code--off .code__cell { border-style: dashed; background: var(--shut); color: var(--on-shut); box-shadow: none; }
.code__box { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; padding: 0; border: 0; background: none; color: transparent; caret-color: transparent; font: inherit; font-size: var(--type-3); outline: none; cursor: text; }
.code__box::selection { background: transparent; }
</style>
