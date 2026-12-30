<script setup>
/*
 * One titled part of a page: a quiet heading, a line about it, and beneath it the region it names.
 *
 * `framed` lays a sheet under a table or a list: one tile, ruled inside.
 */
import { provide, useId } from 'vue';
import NoteLine from './ui/NoteLine.vue';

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
        <NoteLine v-if="subtitle" class="section__subtitle" :notes="[subtitle]" />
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
    gap: var(--space-2) var(--space-4);
    margin-block-end: var(--space-3);
}
.section__names { flex: 1 1 16rem; min-width: 0; }
.section__title {
    margin: 0;
    font-size: var(--type-2);
    line-height: var(--leading-body);
    font-weight: var(--weight-word);
    color: var(--text);
}
/* Without a subtitle or a button beside it a quiet heading takes no room at all. */
.section__head--quiet:not(:has(.section__subtitle, .section__names ~ *)) { margin: 0; }
.section__frame {
    --table-inset: var(--space-5);
    --control-ground: var(--up);
    overflow: hidden;
    background: var(--tile);
    border-radius: var(--corner-tile);
}
@media (max-width: 640px) { .section__frame { --table-inset: var(--space-4); } }
</style>
