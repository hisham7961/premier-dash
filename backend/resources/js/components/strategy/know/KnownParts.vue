<script setup>
/*
 * What is known of the company, part by part: a block for every statement, in the hue of who says so, and a hatched place where nothing is
 * written. A part leads to where it is read, or to where its first statement is added.
 *
 *     <KnownParts :parts="[{ key, name, held, blocks: ['proven' | 'said' | 'found' | 'guess' | 'open'], says, to }]" :label :legend="[{ key, name }]" />
 */
import { RouterLink } from 'vue-router';

defineProps({ parts: { type: Array, required: true }, legend: { type: Array, required: true }, label: { type: String, required: true } });
const MOST = 14;
</script>

<template>
  <div class="known">
    <ul :aria-label="label">
      <li v-for="part in parts" :key="part.key" :class="{ 'is-bare': part.blocks.length === 0 }">
        <component :is="part.to ? RouterLink : 'div'" v-bind="part.to ? { to: part.to } : {}" class="known__part">
          <span class="known__name">{{ part.name }}</span>
          <b class="num">{{ part.held }}</b>
          <span class="known__run" aria-hidden="true"><i v-for="(one, at) in part.blocks.slice(0, MOST)" :key="at" :class="`is-${one}`" /></span>
          <span class="sr-only">{{ part.says }}</span>
        </component>
      </li>
    </ul>
    <p class="known__legend"><span v-for="one in legend" :key="one.key"><i :class="`is-${one.key}`" aria-hidden="true" />{{ one.name }}</span></p>
  </div>
</template>

<style scoped>
.known { display: grid; gap: var(--space-4); margin-block: auto; }
.known ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: var(--space-1) var(--space-5); margin: 0; padding: 0; list-style: none; }
.known__part { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: 5px var(--space-2); padding-block: var(--space-2); color: var(--text); text-decoration: none; font-size: var(--type-1); line-height: var(--leading-head); }
a.known__part:hover .known__name { text-decoration: underline; }
.known__part b { font-size: var(--type-2); font-weight: var(--weight-figure); }
.known__run { grid-column: 1 / -1; display: grid; grid-template-columns: repeat(14, minmax(0, 1fr)); gap: 3px; min-block-size: 18px; }
.known i { block-size: 18px; border-radius: 4px; }
.known .is-proven { background: linear-gradient(var(--teal-lit), var(--teal-deep)); }
.known .is-said { background: linear-gradient(var(--violet-lit), var(--violet-deep)); }
.known .is-found { background: linear-gradient(var(--sky-lit), var(--sky-deep)); }
.known .is-guess { background: repeating-linear-gradient(135deg, var(--text-3) 0 2px, transparent 2px 6px); }
.known .is-open { background: repeating-linear-gradient(135deg, var(--amber-hue) 0 2px, transparent 2px 6px); box-shadow: inset 0 0 0 1.5px var(--amber-hue); }
.known .is-bare { color: var(--text-3); }
.is-bare .known__run { border-radius: 4px; background: repeating-linear-gradient(135deg, var(--rest-lit) 0 1.5px, transparent 1.5px 7px); }
.known__legend { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.known__legend span { display: inline-flex; align-items: center; gap: var(--space-2); }
.known__legend i { inline-size: 14px; block-size: 14px; }
</style>
