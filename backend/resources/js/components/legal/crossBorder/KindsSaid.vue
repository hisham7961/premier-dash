<script setup>
/* Everything that is sold, each a dot: filled where somebody said what it is for tax and customs, a ring where nobody has. */
import DotCount from '../../layout/DotCount.vue';

defineProps({
    said: { type: Number, required: true },
    all: { type: Number, required: true },
    /** What the two are called. */
    names: { type: Array, required: true },
});
</script>

<template>
  <div class="said">
    <DotCount :count="said" :of="all" :across="17" hue="sky" />
    <ul>
      <li v-for="(name, at) in names" :key="name"><i :class="{ full: at === 0 }" aria-hidden="true" /> {{ name }} <b class="num">{{ at === 0 ? said : all - said }}</b></li>
    </ul>
  </div>
</template>

<style scoped>
.said ul { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.said b { color: var(--text); }
.said i { display: inline-block; inline-size: 10px; block-size: 10px; border-radius: 50%; box-shadow: inset 0 0 0 1.5px var(--text-3); }
.said i.full { background: var(--sky); box-shadow: none; }
</style>
