<script setup>
/*
 * A choice of the page that stands in the command bar: a pill that shows what is chosen. Its name is read out and not
 * written, because beside the other pills the choice says it. What there is to say about the choice stays in the page.
 *
 *     <BarField :label="t('legal.frame.period')" :for-id="id"><UiSelect :id="id" … /></BarField>
 */
import InBar from './InBar.vue';
import { sayFieldLabel } from '../../composables/useFieldLabel.js';

const props = defineProps({
    label: { type: String, required: true },
    hint: { type: String, default: null },
    forId: { type: String, default: null },
    /** What is chosen is not known yet: the choice has its place, as wide as it will be. */
    coming: { type: Boolean, default: false },
});
defineOptions({ inheritAttrs: false });

const labelId = sayFieldLabel(props.forId !== null);
</script>

<template>
  <InBar place="scope" :coming="coming">
    <span class="choice" :class="{ 'choice--coming': coming }" :title="label"><label :id="labelId" class="sr-only" :for="forId">{{ label }}</label><slot /></span>
  </InBar>
  <p v-if="hint && !coming" class="choice__hint">{{ hint }}</p>
</template>

<style scoped>
.choice { display: inline-flex; min-width: 0; max-width: 100%; }
.choice :slotted(:is(select, button)) {
    width: auto;
    min-width: 0;
    max-width: min(380px, 100%);
    min-height: 48px;
    border: 0;
    border-radius: var(--corner-pill);
    background-color: var(--tile-b);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    text-overflow: ellipsis;
    box-shadow: inset 0 0 0 1px var(--rim-b), inset 0 1px 0 var(--rim-a);
}
/* Where two are short of room a long name goes on in the next line, and no word is broken in the middle. */
.choice:has(> select), .choice :slotted(select) { min-width: min-content; overflow-wrap: break-word; }
@media (min-width: 1240px) { .choice :slotted(:is(select, button)) { max-width: 330px; min-height: 44px; } }
.choice :slotted(:is(select, button):hover) { background-color: var(--up); }
/* A company is called by its registered name, and most of those are this long. */
.choice--coming :slotted(select) { inline-size: 312px; }
.choice__hint { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
/* A long name takes two lines, and what stands after it shows at the edge. */
@media (max-width: 899px) { .choice :slotted(:is(select, button)) { max-width: min(380px, calc(100vw - 84px)); min-height: 44px; } }
</style>
