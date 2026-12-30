<script setup>
/* What an adviser was asked, each question facing what they said of it: teal where nothing stands against it, amber where something has to be answered first. */
import { computed } from 'vue';
import Facing from './Facing.vue';
import OpenableName from '../../OpenableName.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { hueOfVerdict, standsBehind } from './verdicts.js';
import { isolateFigures } from '../../figureText.js';
import { recordLine, recordName } from '../../../lib/advice.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    reviews: { type: Array, required: true },
    entity: { type: Number, required: true },
});
const { t, locale } = useI18n();
const words = computed(() => ({ t, locale: locale.value }));
const day = (value) => formatDate(value, locale.value);
const rows = computed(() => props.reviews.map((review) => ({
    key: review.id,
    anchor: `review-${review.id}`,
    look: review.verdict ? 'answered' : 'over',
    hue: hueOfVerdict(review.verdict),
    of: review,
    name: recordName(review.subject, words.value),
    line: recordLine(review.subject, words.value),
})));
</script>

<template>
  <Facing :rows="rows">
    <template #ask="{ row: { of: review, name, line } }">
      <h3><OpenableName :to="{ name: 'legal.portal.review', params: { review: review.id }, query: { entity } }"><bdi>{{ name }}</bdi></OpenableName></h3>
      <p v-if="line !== name">{{ isolateFigures(line) }}</p>
      <p v-if="review.question" class="asked"><bdi>{{ review.question }}</bdi></p>
      <p>{{ isolateFigures(t('legal.adviser.askedBy', { who: asWritten(review.asked_by), date: day(review.asked_at) })) }}</p>
    </template>
    <template #reply="{ row: { of: review } }">
      <template v-if="review.verdict">
        <p class="verdict">{{ inLocale(review.verdict_label, 'name', locale) }}</p>
        <p v-if="review.remarks" class="said"><bdi>{{ review.remarks }}</bdi></p>
        <p>{{ isolateFigures(t('legal.portal.reviews.answered', { date: day(review.answered_at) })) }}</p>
        <p v-for="line in standsBehind(review, words)" :key="line">{{ isolateFigures(line) }}</p>
        <p v-if="review.versions.moved_since_answered" class="moved">{{ t('legal.adviser.movedSinceAnswered') }}</p>
      </template>
      <template v-else>
        <p class="over">{{ inLocale(review.state_label, 'name', locale) }}</p>
        <p v-if="review.taken_back_because">{{ inLocale(review.taken_back_because, 'text', locale) }}</p>
      </template>
    </template>
  </Facing>
</template>

<style scoped>
p.asked { max-width: 46rem; font-size: var(--type-2); color: var(--text); }
p.verdict { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
p.said { font-size: var(--type-2); color: var(--text); white-space: pre-line; }
p.over, p.moved { font-weight: var(--weight-name); color: var(--text); }
h3 :deep(a:not(:hover)) { text-decoration: none; }
</style>
