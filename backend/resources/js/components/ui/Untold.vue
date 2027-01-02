<script setup>
/*
 * A reason once, and under it the names of the figures it holds for (`untoldOf`), with the day they would hold for where `when` says one.
 *
 *     <Untold :groups="untoldOf(items, { t, locale }).untold" />
 */
import { isolateFigures } from '../figureText.js';

defineProps({ groups: { type: Array, required: true } });
</script>

<template>
  <dl v-if="groups.length" class="untold">
    <div v-for="one in groups" :key="one.why"><dt>{{ isolateFigures(one.why) }}</dt><dd><span v-for="name in one.names" :key="name"><bdi>{{ name }}</bdi></span><span v-if="one.when">{{ isolateFigures(one.when) }}</span></dd></div>
  </dl>
</template>

<style scoped>
.untold { display: grid; gap: var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.untold dt { color: var(--text-2); font-weight: 400; }
.untold dd { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-1) 0 0; color: var(--text-3); }
</style>
