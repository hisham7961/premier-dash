<script setup>
/*
 * The lines of a return a company uses, each a box with its name and the taxes that are reported on it: solid where a tax falls on it,
 * open where none does. The taxes nobody has decided about stand in a hatched box of their own.
 */
defineProps({
    /** `{ key, name, taxes: [name] }` */
    lines: { type: Array, required: true },
    undecided: { type: Array, default: () => [] },
    title: { type: String, required: true },
    /** What the box of the undecided ones is called. */
    open: { type: String, required: true },
});
</script>

<template>
  <section class="lines">
    <h3>{{ title }}</h3>
    <ul>
      <li v-if="undecided.length > 0" class="box box--open"><span>{{ open }}</span> <b><bdi v-for="name in undecided" :key="name">{{ name }}</bdi></b></li>
      <li v-for="line in lines" :key="line.key" class="box" :class="{ 'box--used': line.taxes.length > 0 }"><span>{{ line.name }}</span> <b v-if="line.taxes.length > 0"><bdi v-for="name in line.taxes" :key="name">{{ name }}</bdi></b></li>
    </ul>
  </section>
</template>

<style scoped>
.lines h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.lines ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(128px, 1fr)); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.box { display: flex; flex-direction: column; justify-content: space-between; gap: var(--space-1); min-block-size: 60px; padding: var(--space-2) var(--space-3); border: 1.5px dashed var(--hatch); border-radius: var(--corner-inner); font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.box b { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-weight: var(--weight-name); }
.box--used { border: 0; background: var(--sky-fill); color: var(--sky-on); }
.box--open { border: 1.5px solid var(--accent, currentcolor); color: var(--text); }
</style>
