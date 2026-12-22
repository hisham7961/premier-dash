<script setup>
/* One thing read off a paper, with the passage that says so. */
import QuoteText from './QuoteText.vue';

defineProps({
    name: { type: String, required: true },
    /** `{ quote, quote_withheld, cited_page, cited_line, cited_section }`. */
    passage: { type: Object, required: true },
});
</script>

<template>
  <li class="read">
    <div class="read__body">
      <div class="read__head">
        <h3 class="read__name" :class="{ 'read__name--quiet': $slots.value }">{{ name }}</h3>
        <slot name="marks" />
      </div>
      <p v-if="$slots.value" class="read__value"><slot name="value" /></p>
      <QuoteText :passage="passage" />
      <slot />
    </div>
    <div v-if="$slots.acts" class="read__acts"><slot name="acts" /></div>
  </li>
</template>

<style scoped>
.read {
    display: grid;
    gap: 10px 20px;
    padding: 13px 16px;
    border-block-end: 1px solid var(--border);
}
.read:last-child { border-block-end: 0; }
.read__body { min-width: 0; }
.read__head { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; margin-block-end: 4px; }
.read__name { margin: 0; font-size: 14.5px; line-height: 1.6; font-weight: 600; color: var(--text); }
.read__name--quiet { font-size: 13px; font-weight: 500; color: var(--text-muted); }
.read__value { margin: 0 0 6px; font-size: 15px; line-height: 1.6; font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
.read__acts { display: flex; flex-wrap: wrap; align-content: start; gap: 6px; }
.read__acts:empty { display: none; }
@container (min-width: 33rem) {
    .read { grid-template-columns: minmax(0, 1fr) auto; }
    .read__acts { max-width: 15rem; justify-content: flex-end; }
}
</style>
