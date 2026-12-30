<script setup>
/*
 * What an adviser was asked to give a verdict on, with what they said of it and whether the record
 * has changed since. The same rows on both sides of it.
 */
import { computed } from 'vue';
import RowList from '../RowList.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { recordLine, recordName, recordPath, reviewStanding } from '../../../lib/advice.js';
import { today } from '../../../lib/legalRisk.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    reviews: { type: Array, required: true },
    entity: { type: Number, required: true },
    /** On the adviser's own pages, where a row opens the question and not the record. */
    own: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const opens = useOpenable();
const day = (value) => formatDate(value, locale.value);

const rows = computed(() => props.reviews.map((review) => ({
    key: review.id,
    id: `review-${review.id}`,
    of: review,
    name: recordName(review.subject, { t, locale: locale.value }),
    to: props.own
        ? { name: 'legal.portal.review', params: { review: review.id }, query: { entity: props.entity } }
        : opens(recordPath(review.subject, props.entity)),
    about: [
        recordLine(review.subject, { t, locale: locale.value }),
        t('legal.adviser.askedBy', { who: asWritten(review.asked_by), date: day(review.asked_at) }),
        review.state === 'open' && review.wanted_by && {
            text: t('legal.adviser.wantedBy', { date: day(review.wanted_by) }),
            tone: review.wanted_by < today() ? 'danger' : null,
        },
    ],
    quote: review.question,
    ...reviewStanding(review, locale.value, props.own ? t('legal.portal.reviews.yours') : null),
})));
const answered = ({ adviser, answered_at: at }) => t(props.own ? 'legal.portal.reviews.answered' : 'legal.adviser.answeredBy', { who: asWritten(adviser.name), date: day(at) });
</script>

<template>
  <RowList :rows="rows">
    <template #within="{ row: { of: review } }">
      <div v-if="review.verdict" class="reply">
        <p class="reply__who">{{ isolateFigures(answered(review)) }}</p>
        <p v-if="review.remarks" class="reply__text"><bdi>{{ review.remarks }}</bdi></p>
        <p v-if="review.signed_as" class="reply__who">{{ t('legal.adviser.signedAs', { as: asWritten(review.signed_as) }) }}</p>
        <p v-if="review.vouched" class="reply__who">{{ isolateFigures(t('legal.adviser.vouchedBy', { who: asWritten(review.vouched.by), date: day(review.vouched.at) })) }}</p>
        <p v-if="review.signed_before_vouching" class="reply__who">{{ inLocale(review.signed_before_vouching, 'text', locale) }}</p>
        <p v-if="review.given_outside" class="reply__moved">{{ inLocale(review.given_outside, 'text', locale) }}</p>
        <p v-if="review.versions.moved_since_answered" class="reply__moved">{{ t('legal.adviser.movedSinceAnswered') }}</p>
      </div>
      <p v-else-if="review.taken_back_because" class="reply reply__who">{{ inLocale(review.taken_back_because, 'text', locale) }}</p>
      <p v-else-if="review.state === 'open' && review.versions.moved_since_asked" class="reply reply__moved">{{ t('legal.adviser.movedSinceAsked') }}</p>
    </template>
    <template v-if="$slots.acts" #acts="{ row }"><slot name="acts" :review="row.of" /></template>
  </RowList>
</template>

<style scoped>
.reply { margin-block-start: var(--space-2); }
.reply p, p.reply { max-width: 46rem; margin-block-end: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.reply p { margin-block-start: 0; }
.reply__who, p.reply__who { color: var(--text-2); }
.reply__text { padding-inline-start: var(--space-3); color: var(--text); white-space: pre-line; border-inline-start: 2px solid var(--edge); }
.reply .reply__moved, p.reply__moved { font-weight: var(--weight-name); color: var(--amber-ink); }
</style>
