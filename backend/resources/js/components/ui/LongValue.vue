<script setup>
/*
 * A value that is one long word — an email address, a tax number, a reference, an account on another system — set in a
 * column narrower than itself.
 *
 *     <LongValue :value="customer.email" dir="ltr" />
 *
 * It breaks **where the value itself has a separator** and nowhere else. Left to the browser, such a value either runs
 * past its column or is cut with `overflow-wrap: anywhere`, which breaks it in the middle of a word:
 * `accounts.payable@medora-distribu | tion.example` reads as two halves of nothing, and a reader copying it out by eye
 * has no way to tell whether the break is in the address. Broken after `@`, `.` or `-` the two lines are each a piece
 * of the value that can be read and said aloud.
 *
 * The break opportunities are real elements (`<wbr>`), not styling: the browser takes one only when the line needs it,
 * and what is copied out of the page is the value unchanged. A piece with no separator in it and wider than the column
 * is still broken rather than allowed to widen the sheet it stands in — the last resort, not the first.
 */
import { computed } from 'vue';

const props = defineProps({
    value: { type: [String, Number], default: '' },
});

/* After a separator, not before it: the mark stays on the line it belongs to, as it is read. */
const parts = computed(() => String(props.value ?? '').split(/(?<=[@./\\_+,;:=&?-])/u).filter((part) => part !== ''));
</script>

<template>
  <span class="long"><template v-for="(part, index) in parts" :key="index">{{ part }}<wbr v-if="index < parts.length - 1"></template></span>
</template>

<style scoped>
.long { overflow-wrap: break-word; }
</style>
