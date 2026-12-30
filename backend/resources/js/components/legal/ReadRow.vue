<script setup>
/*
 * One clause of a paper, and what is said beside it.
 *
 * The clause keeps the wide column and is set to be read. In the narrow one before it stands what it was read as: its
 * name, what it comes to, how sure anybody is of it, and what may be done about it. In a narrow place the saying comes
 * first and the clause under it. Where no words were copied the name has the row, and the acts stand at its end.
 */
import QuoteText from './QuoteText.vue';

defineProps({
    name: { type: String, required: true },
    /** `{ quote, quote_withheld, cited_page, cited_line, cited_section }`. */
    passage: { type: Object, required: true },
});
</script>

<template>
  <li class="read" :class="{ 'read--bare': !passage.quote }">
    <div class="read__said">
      <h3 class="read__name" :class="{ 'read__name--quiet': $slots.value }">{{ name }}</h3>
      <p v-if="$slots.value" class="read__value"><slot name="value" /></p>
      <div v-if="$slots.marks" class="read__marks"><slot name="marks" /></div>
    </div>
    <div class="read__clause">
      <QuoteText :passage="passage" reads />
      <slot />
    </div>
    <div v-if="$slots.acts" class="read__acts"><slot name="acts" /></div>
  </li>
</template>

<style scoped>
.read { display: grid; gap: var(--space-3) var(--space-6); }
.read__said, .read__clause { min-width: 0; }
.read__name { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.read__name--quiet { font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
.read__value { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.read__marks { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin-block-start: var(--space-1); }
.read__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.read__acts:empty, .read__marks:empty { display: none; }
/* What was said and what may be done stand beside the clause; read aloud or on a phone, the clause comes before the acts. */
@container (min-width: 40rem) {
    .read { grid-template-columns: minmax(12rem, 2fr) minmax(0, 5fr); grid-template-rows: auto 1fr; align-items: start; }
    .read__clause { grid-column: 2; grid-row: 1 / span 2; }
    .read--bare { grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-5); }
    .read--bare .read__clause { grid-column: 1; grid-row: 2; }
    .read--bare .read__acts { grid-column: 2; grid-row: 1 / span 2; justify-content: flex-end; }
}
</style>
