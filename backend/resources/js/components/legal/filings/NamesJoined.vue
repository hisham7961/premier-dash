<script setup>
/* What a figure is called here on the one side, and joined to it what the authority's taxonomy calls it on the other. */
/** A name of a taxonomy is several words without a space: where it has no room it breaks between two of them. */
const wordsOf = (name) => String(name).split(/(?<=[a-z])(?=[A-Z])/);

defineProps({ /** `[{ key, figure, name }]` */ pairs: { type: Array, required: true } });
</script>

<template>
  <ul class="pairs">
    <li v-for="pair in pairs" :key="pair.key"><span><bdi>{{ pair.figure }}</bdi></span><i aria-hidden="true" /><b><bdi><template v-for="(word, at) in wordsOf(pair.name)" :key="at"><wbr v-if="at > 0">{{ word }}</template></bdi></b></li>
  </ul>
</template>

<style scoped>
.pairs { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.pairs li { display: grid; grid-template-columns: minmax(0, 1fr) minmax(16px, 72px) minmax(0, 1fr); align-items: center; }
.pairs span, .pairs b { padding: var(--space-3) var(--space-4); border-radius: var(--corner-small); overflow-wrap: anywhere; }
.pairs span { background: var(--up); }
.pairs b { background: var(--sky-fill); color: var(--sky-on); font-weight: var(--weight-name); }
.pairs i { block-size: 3px; background: var(--sky); }
</style>
