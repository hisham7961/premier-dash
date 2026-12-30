<script setup>
/*
 * The versions of something in the order they were made, from the left: the one that holds is full, and each opens where it can be opened.
 *
 *     <VersionLine :versions="[{ key, name, when, note, isNow, to }]" :label />
 */
import { isolateFigures } from '../../figureText.js';
import { RouterLink } from 'vue-router';

defineProps({ versions: { type: Array, required: true }, label: { type: String, required: true } });
</script>

<template>
  <ol class="versions" :aria-label="label">
    <li v-for="one in versions" :key="one.key" :class="{ 'is-now': one.isNow }">
      <component :is="one.to ? RouterLink : 'div'" v-bind="one.to ? { to: one.to } : {}" class="versions__one"><b>{{ one.name }}</b><span>{{ isolateFigures(one.when) }}</span><small v-if="one.note"><bdi>{{ one.note }}</bdi></small></component>
    </li>
  </ol>
</template>

<style scoped>
.versions { direction: ltr; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: var(--space-5) 0; margin: 0; padding: 0; list-style: none; }
.versions li { position: relative; padding-block-start: var(--space-6); }
.versions li::before { content: ''; position: absolute; inset-block-start: 10px; inset-inline: 0; block-size: 4px; background: var(--rest-lit); }
.versions li::after { content: ''; position: absolute; inset-block-start: 0; inset-inline-start: 0; inline-size: 24px; block-size: 24px; border-radius: 50%; background: var(--rest-lit); }
.versions .is-now::after { background: radial-gradient(circle at 35% 30%, var(--teal-lit), var(--teal-deep)); }
.versions .is-now::before { background: repeating-linear-gradient(90deg, var(--rest-lit) 0 6px, transparent 6px 12px); }
.versions__one { display: grid; gap: 2px; padding-inline-end: var(--space-4); color: var(--text); text-decoration: none; font-size: var(--type-1); line-height: var(--leading-body); }
:dir(rtl) > .versions__one { direction: rtl; text-align: end; }
a.versions__one:hover b { text-decoration: underline; }
.versions b { font-size: var(--type-3); font-weight: var(--weight-name); }
.versions span { color: var(--text-2); }
.versions small { font-size: var(--type-1); color: var(--text-3); }
</style>
