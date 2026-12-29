<script setup>
/*
 * The lists that are kept, each by name with a mark for every thing on it by how that stands: one sees which list is well looked after and
 * where something is late, before a word is read.
 *
 *     <ListBoard :lists="[{ key, to, name, stands: [{ code, name, count }], lines, rests }]" />
 */
import StandMark from '../../marks/StandMark.vue';
import { isolateFigures } from '../../figureText.js';
import { RouterLink } from 'vue-router';

defineProps({ lists: { type: Array, required: true } });
const MOST = 12;
</script>

<template>
  <ul class="board">
    <li v-for="one in lists" :key="one.key" :class="{ 'is-resting': one.rests }">
      <RouterLink class="board__name" :to="one.to"><bdi>{{ one.name }}</bdi></RouterLink>
      <p class="board__stands"><span v-for="stand in one.stands" :key="stand.code"><StandMark v-for="n in Math.min(MOST, stand.count)" :key="n" :code="stand.code" :size="24" /><small>{{ isolateFigures(stand.name) }}</small></span></p>
      <p v-for="line in one.lines" :key="line" class="board__line">{{ isolateFigures(line) }}</p>
    </li>
  </ul>
</template>

<style scoped>
.board { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); gap: 10px; margin: 0; padding: 0; list-style: none; }
.board li { position: relative; display: flex; flex-direction: column; gap: var(--space-2); min-block-size: 156px; padding: var(--space-5); border-radius: var(--corner-tile); background: var(--tile); }
.board .is-resting { background: none; box-shadow: inset 0 0 0 1.5px var(--ring-rest); }
.board__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.board__name::after { content: ''; position: absolute; inset: 0; border-radius: inherit; }
.board li:hover .board__name { text-decoration: underline; }
.board p { margin: 0; }
.board__stands { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); }
.board__stands span { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 4px; }
.board p.board__stands { margin-block-start: auto; }
.board__stands small { margin-inline-start: var(--space-1); font-size: var(--type-1); color: var(--text-2); }
.board__line { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
