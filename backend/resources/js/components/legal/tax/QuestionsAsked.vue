<script setup>
/*
 * What was asked of each country, as marks beside its name: solid once an adviser has concluded it, hatched where a rule indicates it
 * and nobody has concluded it, an open outline where no rule does. None of the three is a clearance, and each mark opens its question.
 */
defineProps({
    /** `{ key, name, answers: [{ id, asks, says, look }] }`, `look` being concluded, indicated or open. */
    places: { type: Array, required: true },
});
defineEmits(['open']);
</script>

<template>
  <ul class="places">
    <li v-for="place in places" :key="place.key">
      <b><bdi>{{ place.name }}</bdi></b>
      <div class="marks">
        <button v-for="one in place.answers" :key="one.id" type="button" class="mark" @click="$emit('open', one.id)">
          <svg class="mark__size" aria-hidden="true"><rect x="1" y="1" width="calc(100% - 2px)" height="calc(100% - 2px)" rx="12" :class="`is-${one.look}`" /></svg>
          <span>{{ one.asks }}<span class="sr-only">. {{ one.says }}</span></span>
        </button>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.places { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.places b { display: block; margin-block-end: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.marks { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-2) var(--space-3); }
.mark { display: grid; align-content: start; gap: var(--space-2); min-width: 0; padding: 0; border: 0; background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); line-height: var(--leading-head); text-align: start; cursor: pointer; }
.mark:hover { color: var(--text); }
.mark__size { inline-size: 100%; block-size: 44px; }
.mark__size rect { fill: none; stroke: var(--hatch); stroke-width: 1.5; stroke-dasharray: 5 5; }
.mark__size .is-indicated { fill: url(#hatch-sky); stroke: none; }
.mark__size .is-concluded { fill: var(--sky); stroke: none; }
</style>
