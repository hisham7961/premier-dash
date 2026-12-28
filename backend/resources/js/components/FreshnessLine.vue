<script setup>
/* How old the figures of this page are: a word in the command bar, whichever part of the page asks for it. */
import DataState from './frame/DataState.vue';

defineProps({
    freshness: { type: Object, default: null },
});
</script>

<template>
    <DataState :freshness="freshness" />
</template>
