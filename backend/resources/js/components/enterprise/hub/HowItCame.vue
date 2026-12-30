<script setup>
/*
 * The way of an event from the day it happened to the moment it was told, as stations on one thread: time runs from left to
 * right, on a phone from top to foot. The last station opens onto whoever heard, which stands beside or under it.
 */
defineProps({
    /** `[{ key, name, at, says: [], code, look }]`; `look` is `open` where it is not over. */
    stations: { type: Array, required: true },
    label: { type: String, required: true },
});
</script>

<template>
  <section class="came" :aria-label="label">
    <h3 class="sr-only">{{ label }}</h3>
    <ol :style="{ '--n': stations.length }">
      <li v-for="one in stations" :key="one.key" :class="{ 'is-open': one.look === 'open' }">
        <i aria-hidden="true" />
        <div>
          <h4>{{ one.name }}</h4>
          <p v-if="one.at" class="came__at"><bdi>{{ one.at }}</bdi></p>
          <p v-if="one.code"><code dir="ltr">{{ one.code }}</code></p>
          <p v-for="line in one.says" :key="line"><bdi>{{ line }}</bdi></p>
        </div>
      </li>
    </ol>
  </section>
</template>

<style scoped>
.came ol { direction: ltr; display: grid; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); margin: 0; padding: 0; list-style: none; }
.came li { position: relative; display: grid; justify-items: center; align-content: start; gap: var(--space-3); padding-inline: var(--space-2); text-align: center; }
.came i { z-index: 1; inline-size: 22px; block-size: 22px; border: 5px solid var(--aqua-hue); border-radius: var(--corner-pill); background: var(--ground, var(--tile)); }
.came li:last-child i { background: var(--aqua-hue); }
/* The thread leads on from each station; from the last it runs out towards whoever heard. */
.came li::before, .came li:last-child::after { content: ''; position: absolute; inset-block-start: 9px; block-size: 4px; background: var(--aqua-hue); }
.came li::before { inset-inline: -50% 50%; }
.came li:first-child::before { display: none; }
.came li:last-child::after { inset-inline: 50% 0; background: linear-gradient(to right, var(--aqua-hue), transparent); }
.came .is-open i { border-style: dashed; background: var(--ground, var(--tile)); }
[dir='rtl'] .came li > div { direction: rtl; }
h4, .came p { margin: 0; }
h4 { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.came p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.came .came__at { color: var(--text-2); }
code { font-size: var(--type-1); overflow-wrap: anywhere; }
@media (max-width: 720px) {
    .came ol { direction: inherit; grid-template-columns: minmax(0, 1fr); }
    .came li { grid-template-columns: auto minmax(0, 1fr); justify-items: start; padding: 0 0 var(--space-5); text-align: start; }
    .came li::before { display: none; }
    .came li::after, .came li:last-child::after { content: ''; position: absolute; inset-block: 11px -11px; inset-inline: 9px auto; inline-size: 4px; block-size: auto; background: var(--aqua-hue); }
    .came li:last-child { padding-block-end: 0; }
    .came li:last-child::after { inset-block-end: 0; background: linear-gradient(to bottom, var(--aqua-hue), transparent); }
}
</style>
