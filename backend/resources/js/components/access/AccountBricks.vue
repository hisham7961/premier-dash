<script setup>
/*
 * The accounts of a chart, a brick with its number for each, stood on the category it was put into. What nobody has put anywhere is
 * hatched, and stands first: it is counted, and in the wrong place.
 *
 *     <AccountBricks :stacks="[{ key, name, isOpen: true, codes: ['5000', '609100'] }]" :more="(n) => t('…', { n })" />
 */
defineProps({ stacks: { type: Array, required: true }, more: { type: Function, required: true } });
const MOST = 12;
</script>

<template>
  <ul class="stacks" :style="{ '--tall': stacks.reduce((sum, one) => sum + one.codes.length, 0) <= 12 ? '92px' : '46px' }">
    <li v-for="stack in stacks" :key="stack.key" class="stack" :class="{ 'stack--open': stack.isOpen }" :style="{ '--many': Math.min(MOST, stack.codes.length) }">
      <span class="stack__bricks"><bdi v-for="code in stack.codes.slice(0, MOST)" :key="code" class="brick num">{{ code }}</bdi><span v-if="stack.codes.length > MOST" class="stack__more">{{ more(stack.codes.length - MOST) }}</span></span>
      <span class="stack__name">{{ stack.name }}</span>
    </li>
  </ul>
</template>

<style scoped>
.stacks { display: flex; flex: 1; flex-wrap: wrap; align-items: end; gap: var(--space-4) var(--space-3); margin: 0; padding: 0; list-style: none; }
.stack { display: grid; flex: var(--many) 1 calc(80px + var(--many) * 16px); gap: var(--space-2); }
.stack__bricks { display: flex; flex-wrap: wrap-reverse; gap: var(--space-1); padding-block-end: var(--space-2); border-block-end: 3px solid var(--teal-hue); }
.brick { display: grid; flex: 1 1 84px; place-items: center; min-block-size: var(--tall); padding-inline: var(--space-2); border-radius: var(--corner-small); background: linear-gradient(120deg, var(--teal-from), var(--teal-to)); color: var(--teal-on); font-size: var(--type-1); font-weight: var(--weight-figure); }
.stack--open .stack__bricks { border-block-end-style: dashed; border-block-end-color: var(--text-3); }
.stack--open .brick { border: 1.5px dashed var(--edge); background: var(--hatched); color: var(--text); }
.stack__more { align-self: center; padding-inline: var(--space-2); color: var(--text-2); font-size: var(--type-1); }
.stack__name { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
</style>
