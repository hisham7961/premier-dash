<script setup>
/* Papers that can be made, each as a sheet with its name on it. A draft bears a hatched band, because making it files nothing. */
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';

defineProps({
    /** `[{ key, name, to, followed, about, state }]` */
    papers: { type: Array, required: true },
    draft: Boolean,
});
</script>

<template>
  <ul class="shelf">
    <li v-for="paper in papers" :key="paper.key">
      <div class="shelf__paper" aria-hidden="true"><i v-for="n in 6" :key="n" /><Stretch v-if="draft" class="shelf__draft" look="open" :round="0" /></div>
      <div>
        <h3><OpenableName :to="paper.to" @click="paper.followed"><bdi>{{ paper.name }}</bdi></OpenableName></h3>
        <p v-if="paper.state"><b>{{ paper.state }}</b></p>
        <p v-for="line in paper.about" :key="line">{{ line }}</p>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.shelf { display: grid; flex: 1 1 auto; grid-auto-rows: 1fr; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.shelf li { display: grid; grid-template-columns: minmax(84px, 168px) minmax(0, 1fr); align-items: center; gap: var(--space-5); }
.shelf__paper { min-block-size: 104px; block-size: 100%; max-block-size: 238px; }
.shelf__paper { position: relative; display: grid; align-content: space-between; gap: var(--space-1); padding: var(--space-5) var(--space-3) var(--space-6); overflow: clip; background: var(--bone); border-radius: var(--corner-small); border-start-end-radius: var(--corner-tile); }
.shelf__paper i { block-size: 4px; background: color-mix(in srgb, var(--on-bone) 22%, transparent); }
.shelf__paper i:nth-of-type(3n + 2) { inline-size: 72%; }
.shelf__paper i:nth-of-type(3n) { inline-size: 48%; }
.shelf__draft { position: absolute; inset-inline: 0; inset-block-end: 0; inline-size: 100%; block-size: 20px; }
.shelf h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.shelf h3 :deep(a) { color: inherit; }
.shelf p { margin: var(--space-1) 0 0; max-width: 52ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 640px) { .shelf li { grid-template-columns: 84px minmax(0, 1fr); align-items: start; gap: var(--space-4); } .shelf { grid-auto-rows: auto; } .shelf__paper { min-block-size: 84px; block-size: 84px; padding-block-start: var(--space-4); } }
</style>
