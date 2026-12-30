<script setup>
/*
 * Reviews under one another, in the order the server gave them. With `once` what all of them agree on, why each is reviewed and that it
 * waits, is said under the last one and not in every row.
 */
import { computed } from 'vue';
import LineRows from '../shared/LineRows.vue';
import ReviewRow from './ReviewRow.vue';
import { inOneLine, saidIn } from '../../../lib/bilingual.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ reviews: { type: Array, required: true }, once: Boolean });

const { t, locale } = useI18n();
const auth = useAuthStore();
const isMine = (review) => review.state.code === 'waiting' && review.reviewer?.id === `u${auth.user?.id}`;
const agreed = computed(() => (props.once && props.reviews.length > 2 ? ['kind', 'why', 'state'].filter((key) => props.reviews.every((one) => !one.verdict && one[key]?.code === props.reviews[0][key]?.code)) : []));
</script>

<template>
  <div>
    <LineRows><ReviewRow v-for="one in reviews" :key="one.id" :review="one" :mine="isMine(one)" :without="agreed" /></LineRows>
    <p v-if="agreed.length > 0" class="agreed">{{ t('workforce.quality.overview.allOf', { words: inOneLine(agreed.map((key) => saidIn(reviews[0][key], locale)), locale) }) }}</p>
  </div>
</template>

<style scoped>
.agreed { margin: var(--space-3) 0 0; padding-inline: var(--table-inset, 0); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
