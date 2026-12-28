<script setup>
/* Reviews under one another, in the order the server gave them. */
import LineRows from '../shared/LineRows.vue';
import ReviewRow from './ReviewRow.vue';
import { useAuthStore } from '../../../stores/auth.js';

defineProps({ reviews: { type: Array, required: true } });

const auth = useAuthStore();
const isMine = (review) => review.state.code === 'waiting' && review.reviewer?.id === `u${auth.user?.id}`;
</script>

<template>
  <LineRows><ReviewRow v-for="one in reviews" :key="one.id" :review="one" :mine="isMine(one)" /></LineRows>
</template>
