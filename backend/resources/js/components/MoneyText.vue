<script setup>
/* Money: `FigureText`, with the reason where there is none. The currency always stands beside the amount, unless the caller says it stands elsewhere. */
import FigureText from './ui/FigureText.vue';

defineProps({
    metric: { type: Object, default: null },
    value: { type: [String, Number], default: null },
    currency: { type: String, default: null },
    decimals: { type: Number, default: null },
    compact: { type: Boolean, default: false },
    signed: { type: Boolean, default: false },
    showCurrency: { type: Boolean, default: true },
    /** `positive`, `danger` or `neutral` where somebody else has judged the amount: its own sign then colours nothing. */
    tone: { type: String, default: null },
});
</script>

<template>
    <FigureText v-bind="$props" reason />
</template>
