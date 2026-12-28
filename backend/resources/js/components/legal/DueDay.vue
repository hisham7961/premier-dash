<script setup>
/*
 * A day that counts, with its weight: the day itself in the type of its place, and under it how far off it is.
 *
 *     <DueDay :on="duty.due_on" />                   at the end of a row
 *     <template #figure><DueDay :on="…" /></template>      beside a record's name, where a figure would stand
 *
 * The day carries its year, because a day in law is quoted and looked up again. A matter that is over keeps its day and says nothing of how far off it
 * is, because nothing is due any more (`over`). Where no day is known the slot says so in words.
 */
import { computed } from 'vue';
import DaysAway from './DaysAway.vue';
import { formatDate } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    on: { type: String, default: null },
    /** Days before it at which it wants attention. */
    soon: { type: Number, default: 14 },
    over: { type: Boolean, default: false },
    /** The days left as the server counted them, where it did. */
    left: { type: Number, default: null },
});

const { locale } = useI18n();
const day = computed(() => formatDate(props.on, locale.value));
</script>

<template>
  <span v-if="on" class="due">
    <bdi class="due__day">{{ day }}</bdi>
    <DaysAway v-if="!over" :on="on" :soon="soon" :left="left" class="due__away" />
  </span>
  <span v-else class="due due--none"><slot /></span>
</template>

<style scoped>
.due { display: inline-grid; justify-items: inherit; font-variant-numeric: tabular-nums; }
.due__day { white-space: nowrap; }
.due__away { white-space: nowrap; line-height: var(--leading-body); }
.due--none { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-3); }
.due--none:empty { display: none; }
</style>
