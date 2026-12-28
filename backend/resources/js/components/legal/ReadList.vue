<script setup>
/*
 * A paper that is read, clause by clause: beside each clause what is said of it, and what a person may decide about
 * it. `ReadRow` is one of them.
 */
</script>

<template>
  <ul class="reads"><slot /></ul>
</template>

<style scoped>
.reads {
    container-type: inline-size;
    display: grid;
    gap: var(--space-6);
    margin: 0;
    padding: var(--space-5) var(--table-inset, var(--space-5));
    list-style: none;
    background: var(--table-ground, var(--tile));
    border-radius: var(--corner-tile);
}
@media (max-width: 640px) { .reads { padding-inline: var(--table-inset, var(--space-4)); } }
</style>
