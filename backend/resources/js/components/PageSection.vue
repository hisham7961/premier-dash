<script setup>
/*
 * One titled part of a page: a quiet heading, and beneath it the region it names.
 *
 * `framed` draws the border a table needs on a wide screen. On a phone a table is a list of cards
 * with borders of their own, so the frame goes.
 */
import { provide, useId } from 'vue';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    framed: { type: Boolean, default: false },
    /** What stands right above says the title already, a page or a tab of the same name: it is then only read aloud. */
    quiet: { type: Boolean, default: false },
});

const heading = useId();
provide('table.named', { 'aria-labelledby': heading });
</script>

<template>
  <section class="section" :aria-labelledby="heading">
    <header class="section__head" :class="{ 'section__head--quiet': quiet }">
      <div class="section__names">
        <h2 :id="heading" class="section__title" :class="{ 'sr-only': quiet }">{{ title }}</h2>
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
/* Without a subtitle or a button beside it a quiet heading takes no room at all. */
.section__head--quiet:not(:has(.section__subtitle, .section__names ~ *)) { margin: 0; }
@media (min-width: 641px) {
    .section__frame {
        overflow: hidden;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-lg);
    }
}
</style>
