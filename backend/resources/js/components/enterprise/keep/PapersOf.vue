<script setup>
/* The papers something rests on. One the reader may not open is told of and not named. */
import OpenableLink from '../../legal/OpenableLink.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ papers: { type: Array, required: true } });

const { t } = useI18n();
</script>

<template>
  <ul class="papers">
    <li v-for="one in papers" :key="one.id">
      <template v-if="one.title === null">{{ t('enterprise.keep.paperClosed') }}</template>
      <OpenableLink v-else :to="one.link"><bdi>{{ one.title }}</bdi></OpenableLink>
    </li>
  </ul>
</template>

<style scoped>
.papers { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
</style>
