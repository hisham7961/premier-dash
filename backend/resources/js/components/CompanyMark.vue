<script setup>
/** A company by its colour alone, beside its name where the name keeps the colour of the words around it. */
import { companyChipStyle } from '../composables/companyChips.js';

defineProps({
    company: { type: Object, required: true },
    /** It stands on bone, which is as dark as the page is light. */
    onBone: { type: Boolean, default: false },
});
</script>

<template><span class="own" :class="{ 'own--bone': onBone }" :style="companyChipStyle(company)" aria-hidden="true" /></template>

<style scoped>
.own { --own: var(--company-ink-light); --other: var(--company-ink-dark); flex: none; width: 8px; height: 8px; border-radius: var(--corner-pill); background: var(--own); }
.own--bone { background: var(--other); }
:root[data-theme='dark'] .own { --own: var(--company-ink-dark); --other: var(--company-ink-light); }
</style>
