<script setup>
/*
 * The question an adviser is waited for with first, where it is handed in: what it is about, what was asked, the day it is wanted by, and the
 * way to the answer. Whether the answer is a signature is said before it is opened.
 */
import DaysAway from '../DaysAway.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { recordLine, recordName } from '../../../lib/advice.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    review: { type: Object, required: true },
    entity: { type: Number, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);
</script>

<template>
  <Tile rank="signal" :title="t('legal.portal.wants.title')" :grips="grips" :wide="12" class="wants">
    <p v-if="review.wanted_by" class="wants__when"><DaysAway :on="review.wanted_by" :soon="0" /></p>
    <p class="wants__name"><bdi>{{ recordName(review.subject, { t, locale }) }}</bdi></p>
    <p class="wants__line">{{ isolateFigures(recordLine(review.subject, { t, locale })) }}</p>
    <blockquote v-if="review.question"><bdi>{{ review.question }}</bdi></blockquote>
    <p v-if="review.versions.moved_since_asked" class="wants__says">{{ t('legal.adviser.movedSinceAsked') }}</p>
    <template #foot>
      <p class="wants__line">{{ isolateFigures(t('legal.adviser.askedBy', { who: asWritten(review.asked_by), date: day(review.asked_at) })) }}<template v-if="review.wanted_by"><br>{{ isolateFigures(t('legal.adviser.wantedBy', { date: day(review.wanted_by) })) }}</template></p>
      <UiButton variant="primary" :to="{ name: 'legal.portal.review', params: { review: review.id }, query: { entity } }">{{ t(review.needs_a_signature ? 'legal.portal.wants.sign' : 'legal.portal.wants.act') }}</UiButton>
    </template>
  </Tile>
</template>

<style scoped>
.wants p, .wants blockquote { margin: 0; overflow-wrap: anywhere; }
.wants .wants__when { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.wants .wants__when :deep(*) { font-size: inherit; font-weight: inherit; color: inherit; }
.wants .wants__name { margin-block-start: var(--space-3); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.wants__line { font-size: var(--type-1); line-height: var(--leading-body); }
.wants blockquote { margin-block-start: var(--space-3); font-size: var(--type-3); line-height: var(--leading-body); }
.wants .wants__says { margin-block-start: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); }
.wants :deep(.tile__foot) { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-3); }
</style>
