<script setup>
/*
 * One line of an authority's file as a strip, written from left to right in both languages because the file is: every place as long as
 * the characters it takes, with its name. In a file whose places have no length each is as long as the others.
 */
import { computed } from 'vue';

const props = defineProps({
    /** `[{ key, name, width, line }]` in the order of the file; `line` names the record a place is in. */
    places: { type: Array, required: true },
});

const lines = computed(() => Object.entries(Object.groupBy(props.places, ({ line }) => line ?? '')));
</script>

<template>
  <div class="strips">
    <section v-for="[name, all] in lines" :key="name">
      <h3 v-if="name"><bdi>{{ name }}</bdi></h3>
      <ol dir="ltr">
        <li v-for="(place, n) in all" :key="place.key" :class="{ 'is-even': n % 2 }" :style="{ flexGrow: place.width ?? 1 }" :title="place.name"><b>{{ place.key }}</b><span><bdi>{{ place.name }}</bdi></span></li>
      </ol>
    </section>
  </div>
</template>

<style scoped>
.strips { display: grid; gap: var(--space-3); min-width: 0; }
.strips h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.strips ol { display: flex; flex-wrap: wrap; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.strips li { flex: 1 1 64px; display: flex; flex-direction: column; justify-content: space-between; min-inline-size: 0; min-block-size: 76px; padding: var(--space-2) var(--space-3); overflow: hidden; background: var(--sky-fill); border-radius: var(--corner-mark); color: var(--sky-on); font-size: var(--type-0); line-height: var(--leading-head); }
.strips li.is-even { background: var(--bone); color: var(--on-bone); }
.strips li:first-child { border-start-start-radius: var(--corner-inner); border-end-start-radius: var(--corner-inner); }
.strips li:last-child { border-start-end-radius: var(--corner-inner); border-end-end-radius: var(--corner-inner); }
.strips b { font-size: var(--type-2); font-weight: var(--weight-figure); overflow-wrap: anywhere; }
.strips span { overflow-wrap: anywhere; }
</style>
