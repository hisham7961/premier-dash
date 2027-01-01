<script setup>
/*
 * What moved outside, each as the step it took: what it was, hollow, and what it is, full, on one scale of its own, with how far it went large
 * beside it. What cannot be measured says what was there and what is there now. What is doubtful in it stands under it.
 *
 *     <MovedField :moves="[{ id, name, says, to, before, now, was, is, change, day, weight, doubts }]" :label />   `was` and `is` are shares of the larger, or null.
 */
import { isolateFigures } from '../../figureText.js';
import { RouterLink } from 'vue-router';

defineProps({ moves: { type: Array, required: true }, label: { type: String, required: true } });
</script>

<template>
  <ul class="moves" :class="{ 'moves--one': moves.length === 1 }" :aria-label="label">
    <li v-for="one in moves" :key="one.id" :class="`is-${one.weight}`">
      <p class="moves__name"><component :is="one.to ? RouterLink : 'span'" v-bind="one.to ? { to: one.to } : {}"><bdi>{{ one.name }}</bdi></component><small>{{ isolateFigures(one.day) }}</small></p>
      <template v-if="one.was !== null">
        <strong class="num">{{ one.change }}</strong>
        <div class="moves__step">
          <p><i class="was" :style="{ '--share': one.was }" aria-hidden="true" /><span class="sr-only">{{ isolateFigures(one.says) }}</span><bdi aria-hidden="true">{{ one.before }}</bdi></p>
          <p><i class="is" :style="{ '--share': one.is }" aria-hidden="true" /><b aria-hidden="true"><bdi>{{ one.now }}</bdi></b></p>
        </div>
      </template>
      <p v-else class="moves__says">{{ isolateFigures(one.says) }}</p>
      <p v-for="doubt in one.doubts ?? []" :key="doubt" class="moves__doubt">{{ isolateFigures(doubt) }}</p>
    </li>
  </ul>
</template>

<style scoped>
.moves { display: grid; gap: var(--space-5); margin: auto 0; padding: 0; list-style: none; }
.moves li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: var(--space-2) var(--space-4); }
.moves p { margin: 0; }
.moves__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.moves__name a { color: var(--text); text-decoration: none; }
.moves__name a:hover { text-decoration: underline; }
.moves__name small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.moves strong { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.moves--one strong { font-size: var(--type-5); }
.moves__step { grid-column: 1 / -1; display: grid; gap: var(--space-1); }
/* The figure stands at the end of its own bar, and the longest bar leaves it its room. */
.moves__step p { display: flex; align-items: center; gap: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.moves__step b { font-size: var(--type-2); font-weight: var(--weight-figure); color: var(--text); }
.moves__step i { flex: none; inline-size: calc((100% - 8rem) * var(--share)); block-size: 26px; border-radius: var(--corner-mark); }
.moves--one .moves__step i { block-size: 44px; border-radius: var(--corner-small); }
.moves .was { box-shadow: inset 0 0 0 2px var(--rest-lit); }
.moves .is { background: linear-gradient(90deg, var(--sky-deep), var(--sky-lit)); }
.moves .is-major .is { background: linear-gradient(90deg, var(--coral-deep), var(--coral-lit)); }
.moves .moves__doubt { grid-column: 1 / -1; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.moves__says { grid-column: 1 / -1; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
</style>
