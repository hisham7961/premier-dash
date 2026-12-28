<script setup>
/* The mark of the house, from the geometry the apps carry (`tools/icons`). It is as high as it is told to be and takes the colour of the text around it. */
defineProps({ size: { type: String, default: '28px' } });
</script>

<template>
  <svg class="house-mark" :style="{ height: size }" viewBox="300 250 330 530" fill="currentColor" aria-hidden="true" focusable="false">
    <path d="M300 250H400V780H300Z M300 415A165 165 0 1 1 630 415A165 165 0 1 1 300 415Z M400 415A65 65 0 1 0 530 415A65 65 0 1 0 400 415Z" />
  </svg>
</template>

<style scoped>
.house-mark { display: block; flex: none; width: auto; overflow: visible; }
</style>
