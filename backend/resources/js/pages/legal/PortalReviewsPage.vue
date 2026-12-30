<script setup>
/*
 * Everything an adviser was asked under this engagement. The question they are waited for with first is read whole and handed in from the lime
 * piece, its days under it; the next ones stand beside it. Below, every question that is settled faces what was said of it.
 */
import { computed } from 'vue';
import AnswersGiven from '../../components/legal/portal/AnswersGiven.vue';
import AskedDays from '../../components/legal/portal/AskedDays.vue';
import Gripping from '../../components/layout/Gripping.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableName from '../../components/OpenableName.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import WantsAnswer from '../../components/legal/portal/WantsAnswer.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { recordLine, recordName } from '../../lib/advice.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const mine = useMyEngagement();
const reviews = mine.asks((entity, signal) => api.reviews(entity, signal));
const rows = computed(() => reviews.data.value?.data ?? []);
const open = computed(() => rows.value.filter(({ state }) => state === 'open'));
const settled = computed(() => rows.value.filter(({ state }) => state !== 'open'));
const words = computed(() => ({ t, locale: locale.value }));
const day = (value) => formatDate(value, locale.value);
const asked = (one) => isolateFigures(t('legal.adviser.askedBy', { who: asWritten(one.asked_by), date: day(one.asked_at) }));
const wanted = (one) => (one.wanted_by ? isolateFigures(t('legal.adviser.wantedBy', { date: day(one.wanted_by) })) : null);
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.reviews')" :mine="mine" :resource="reviews" form="step">
    <NothingYet v-if="rows.length === 0" :text="t('legal.portal.reviews.none')" />
    <WantsAnswer v-else-if="open.length === 1" :review="open[0]" :entity="mine.entityId.value" draws />
    <Gripping v-else-if="open.length > 1" form="step">
      <template #lead="{ grips }"><WantsAnswer :review="open[0]" :entity="mine.entityId.value" :grips="grips" draws /></template>
      <template #beside="{ grips }">
        <Tile :title="t('legal.portal.wants.then')" :wide="12" :grips="grips">
          <ol class="next">
            <li v-for="one in open.slice(1)" :id="`review-${one.id}`" :key="one.id">
              <h3><OpenableName :to="{ name: 'legal.portal.review', params: { review: one.id }, query: { entity: mine.entityId.value } }"><bdi>{{ recordName(one.subject, words) }}</bdi></OpenableName></h3>
              <p>{{ isolateFigures(recordLine(one.subject, words)) }}</p>
              <p v-if="one.question" class="next__asked"><bdi>{{ one.question }}</bdi></p>
              <AskedDays :from="one.asked_at" :begins="asked(one)" :until="one.wanted_by" :ends="wanted(one)" />
              <p v-if="one.versions.moved_since_asked" class="next__moved">{{ t('legal.adviser.movedSinceAsked') }}</p>
              <UiButton variant="secondary" size="sm" class="next__act" :to="{ name: 'legal.portal.review', params: { review: one.id }, query: { entity: mine.entityId.value } }">{{ t(one.needs_a_signature ? 'legal.portal.wants.sign' : 'legal.portal.wants.act') }}</UiButton>
            </li>
          </ol>
        </Tile>
      </template>
    </Gripping>
    <Tile v-else rank="lead" :title="t('legal.portal.reviews.open')" :wide="12"><p class="none">{{ t('legal.portal.reviews.noneOpen') }}</p></Tile>

    <Tile v-if="settled.length > 0" :title="t('legal.portal.reviews.settled')" :wide="12">
      <AnswersGiven :reviews="settled" :entity="mine.entityId.value" />
    </Tile>
    <p v-if="rows.length > 0" class="keeps">{{ inLocale(reviews.data.value.meta.verdicts, 'text', locale) }}</p>
  </PortalFrame>
</template>

<style scoped>
.next { display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.next li { display: grid; gap: var(--space-2); min-width: 0; scroll-margin-block-start: var(--space-7); }
.next h3, .next p { margin: 0; overflow-wrap: anywhere; }
.next h3 { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.next h3 :deep(a) { color: inherit; text-underline-offset: 3px; }
.next h3 :deep(a:not(:hover)) { text-decoration: none; }
.next p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.next .next__asked { font-size: var(--type-3); color: var(--text); }
.next .next__moved { font-weight: var(--weight-name); color: var(--amber-ink); }
.next__act { justify-self: start; margin-block-start: var(--space-2); }
.none { margin: var(--space-2) 0 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.keeps { max-width: 46rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
