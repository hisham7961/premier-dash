<script setup>
/*
 * One titled part of a page: a quiet heading, and beneath it the region it names.
 *
 * `framed` draws the border a table needs on a wide screen. On a phone a table is a list of cards
 * with borders of their own, so the frame goes.
 */
import { useId } from 'vue';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    framed: { type: Boolean, default: false },
});

const heading = useId();
</script>

<template>
  <section class="section" :aria-labelledby="heading">
    <header class="section__head">
      <div class="section__names">
        <h2 :id="heading" class="section__title">{{ title }}</h2>
        <p v-if="subtitle" class="section__subtitle">{{ subtitle }}</p>
      </div>
      <slot name="actions" />
    </header>
    <div :class="{ section__frame: framed }"><slot /></div>
  </section>
</template>

<style scoped>
.section { min-width: 0; }
.section__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 8px 16px;
    margin-block-end: 8px;
}
.section__names { flex: 1 1 16rem; min-width: 0; }
.section__title {
    margin: 0;
    font-size: 16px;
    line-height: 24px;
    font-weight: 600;
    color: var(--text);
}
.section__subtitle {
    margin: 0;
    max-width: 46rem;
    font-size: 13px;
    line-height: 1.7;
    color: var(--text-muted);
}
@media (min-width: 641px) {
    .section__frame {
        overflow: hidden;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
    }
}
</style>
