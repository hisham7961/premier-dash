<script setup>
/* Papers that can be made, each as a sheet with its name on it. A draft bears a hatched band, because making it files nothing. */
import OpenableName from '../../OpenableName.vue';

defineProps({
    /** `[{ key, name, to, followed, about, state }]` */
    papers: { type: Array, required: true },
    draft: Boolean,
});
</script>

<template>
  <ul class="shelf">
    <li v-for="paper in papers" :key="paper.key">
      <svg viewBox="0 0 120 84" preserveAspectRatio="none" aria-hidden="true"><path d="M8 0H96L120 20V84H0V8Q0 0 8 0Z" fill="var(--bone)" /><path d="M96 0V20H120Z" fill="var(--sky)" /><path d="M12 32H84M12 44H100M12 56H70" stroke="var(--on-bone)" stroke-opacity="0.22" stroke-width="3" fill="none" /><rect v-if="draft" y="68" width="120" height="16" fill="url(#hatch-sky)" /></svg>
      <div>
        <h3><OpenableName :to="paper.to" @click="paper.followed"><bdi>{{ paper.name }}</bdi></OpenableName></h3>
        <p v-if="paper.state"><b>{{ paper.state }}</b></p>
        <p v-for="line in paper.about" :key="line">{{ line }}</p>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.shelf { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.shelf li { display: grid; grid-template-columns: minmax(84px, 168px) minmax(0, 1fr); align-items: center; gap: var(--space-5); }
.shelf svg { display: block; inline-size: 100%; block-size: 104px; }
html[dir='rtl'] .shelf svg { transform: scaleX(-1); }
.shelf h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.shelf h3 :deep(a) { color: inherit; }
.shelf p { margin: var(--space-1) 0 0; max-width: 52ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 640px) { .shelf li { gap: var(--space-3); } .shelf svg { block-size: 72px; } }
</style>
