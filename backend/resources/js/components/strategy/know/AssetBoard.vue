<script setup>
/*
 * Everything the company is found by, on one board: its places, its accounts and its names, each with the mark of the last visit. Read is full,
 * gone is a cross, what was held back is half, and what was never read is hatched; a name is no place and has a bare mark.
 *
 *     <AssetBoard :groups="[{ key, name, items: [{ id, name, to, look, says, isWord }] }]" :label />
 */
import VisitMark from '../../marks/VisitMark.vue';
import { isolateFigures } from '../../figureText.js';
import { RouterLink } from 'vue-router';

defineProps({ groups: { type: Array, required: true }, label: { type: String, required: true } });
</script>

<template>
  <div class="board" role="group" :aria-label="label">
    <section v-for="group in groups" :key="group.key">
      <h3>{{ group.name }} <b class="num">{{ group.held }}</b></h3>
      <ul><li v-for="one in group.items" :key="one.id">
        <RouterLink :to="one.to"><VisitMark :look="one.look" /><span><bdi>{{ one.name }}</bdi><small>{{ isolateFigures(one.says) }}</small></span></RouterLink>
      </li></ul>
    </section>
  </div>
</template>

<style scoped>
.board { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: var(--space-5); margin-block: auto; }
.board h3 { margin: 0 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.board h3 b { margin-inline-start: var(--space-1); font-weight: var(--weight-figure); color: var(--text); }
.board ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.board a { display: grid; grid-template-columns: 22px minmax(0, 1fr); align-items: center; gap: var(--space-3); min-block-size: 44px; padding: var(--space-2) var(--space-3); border-radius: var(--corner-small); background: var(--ring-rest); color: var(--text); text-decoration: none; font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-head); }
.board a:hover span bdi { text-decoration: underline; }
.board span { min-width: 0; overflow-wrap: anywhere; }
.board small { display: block; font-size: var(--type-0); font-weight: var(--weight-text); color: var(--text-3); }
</style>
