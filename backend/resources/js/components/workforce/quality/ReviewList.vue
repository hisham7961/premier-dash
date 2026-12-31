<script setup>
/*
 * Reviews under one another, in the order the server gave them. With `once` what most of them agree on, why they are reviewed, how they stand and
 * what was said, is said under the last one, and a row says only what differs. `near` lights those a drawing over them points at.
 */
import { computed } from 'vue';
import LineRows from '../shared/LineRows.vue';
import ReviewRow from './ReviewRow.vue';
import { amidLine, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    reviews: { type: Array, required: true },
    once: Boolean,
    /** What a heading over them says already: `state`. */
    said: { type: Array, default: () => [] },
    /** In two columns where there is room. */
    two: Boolean,
    near: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const isMine = (review) => review.state.code === 'waiting' && review.reviewer?.id === `u${auth.user?.id}`;
/** What more than half of three or more agree on, by its key. */
const usual = computed(() => {
    if (!props.once || props.reviews.length < 3) return {};

    return Object.fromEntries(['kind', 'why', 'state', 'verdict'].filter((key) => !props.said.includes(key)).map((key) => {
        const [most] = [...Map.groupBy(props.reviews.filter((one) => one[key]), (one) => one[key].code).values()].sort((one, other) => other.length - one.length);

        return [key, most?.length * 2 > props.reviews.length ? most[0][key] : null];
    }).filter(([, word]) => word !== null));
});
const withoutOf = (one) => [...props.said, ...Object.keys(usual.value).filter((key) => one[key]?.code === usual.value[key].code)];
const isEach = computed(() => props.reviews.every((one) => Object.keys(usual.value).every((key) => one[key]?.code === usual.value[key].code)));
const agreed = computed(() => { const words = inOneLine(Object.values(usual.value).map((word, at) => (at === 0 ? saidIn(word, locale.value) : amidLine(saidIn(word, locale.value)))), locale.value); return words === '' ? null : isEach.value ? t('workforce.quality.overview.allOf', { words }) : `${t('workforce.ops.list.mostAre')} ${words}`; });
</script>

<template>
  <div>
    <LineRows :two="two && reviews.length > 3" :class="{ 'is-pointed': near.length > 0 }"><ReviewRow v-for="one in reviews" :key="one.id" :review="one" :mine="isMine(one)" :without="withoutOf(one)" :class="{ 'is-near': near.includes(one.id) }" /></LineRows>
    <p v-if="agreed" class="agreed">{{ agreed }}</p>
  </div>
</template>

<style scoped>
.agreed { margin: var(--space-3) 0 0; padding-inline: var(--table-inset, 0); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
/* The others step back into the third ink, and stay to be read. */
.is-pointed :deep(li:not(.is-near)) { --text: var(--text-3); --text-2: var(--text-3); }
.is-pointed :deep(li:not(.is-near) .one__mark) { opacity: 0.45; }
</style>
