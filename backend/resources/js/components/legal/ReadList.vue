<script setup>
/*
 * Things read off a paper, a row each: what it is, what it says, the words it was read from, and
 * what a person may decide about it. `ReadRow` is one of them.
 */
</script>

<template>
  <ul class="reads"><slot /></ul>
</template>

<style scoped>
.reads {
    container-type: inline-size;
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
</style>
