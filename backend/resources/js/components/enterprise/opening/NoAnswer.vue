<script setup>
/*
 * A view that cannot say anything now: what is so and why, once, on the piece that would have carried its figure, and beside it the
 * ways on. The act that changes it stands in the slot.
 */
import Gripping from '../../layout/Gripping.vue';
import OpeningNeeds from './OpeningNeeds.vue';
import Piece from '../../layout/Piece.vue';
import StateBlock from '../../StateBlock.vue';

defineProps({
    state: { type: String, required: true },
    title: { type: String, default: null },
    body: { type: String, default: null },
    /** It can be asked for again. */
    again: Boolean,
    /** A part of ways out of the page, as the server gives it. */
    ways: { type: Object, default: null },
});
defineEmits(['again']);
</script>

<template>
  <Gripping :form="ways ? 'step' : 'plain'" :wide="7" :rows="[220, 120]" class="no-answer">
    <template #lead="{ grips }">
      <Piece hue="ink" class="no-answer__lead" :grips="grips"><StateBlock :state="state" :title="title" :body="body" :retryable="again" @retry="$emit('again')"><slot /></StateBlock></Piece>
    </template>
    <template v-if="ways" #beside="{ grips }"><OpeningNeeds :block="ways" :grips="grips" /></template>
  </Gripping>
</template>

<style scoped>
.no-answer__lead { display: grid; align-items: center; min-block-size: 340px; padding: var(--space-5); }
.no-answer :deep(.state__title) { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.no-answer :deep(.state__body) { font-size: var(--type-2); line-height: var(--leading-body); }
@media (max-width: 640px) { .no-answer__lead { min-block-size: 0; padding: var(--space-3); } .no-answer :deep(.state__title) { font-size: var(--type-4); } }
</style>
