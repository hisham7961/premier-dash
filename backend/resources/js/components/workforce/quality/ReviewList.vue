<script setup>
/* Reviews under one another, in the order the server gave them. */
import ReviewRow from './ReviewRow.vue';
import { useAuthStore } from '../../../stores/auth.js';

defineProps({ reviews: { type: Array, required: true } });

const auth = useAuthStore();
const isMine = (review) => review.state.code === 'waiting' && review.reviewer?.id === `u${auth.user?.id}`;
</script>

<template>
  <ul class="list"><ReviewRow v-for="one in reviews" :key="one.id" :review="one" :mine="isMine(one)" /></ul>
</template>

<style scoped>
.list { list-style: none; margin: 0; padding: 0; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
</style>
