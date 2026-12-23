<script setup>
/* Everything an adviser was asked under this engagement, what waits for them first. */
import { computed } from 'vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import ReviewRows from '../../components/legal/advisors/ReviewRows.vue';
import { inLocale } from '../../lib/bilingual.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const mine = useMyEngagement();
const reviews = mine.asks((entity, signal) => api.reviews(entity, signal));
const rows = computed(() => reviews.data.value?.data ?? []);
const open = computed(() => rows.value.filter(({ state }) => state === 'open'));
const settled = computed(() => rows.value.filter(({ state }) => state !== 'open'));
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.reviews')" :mine="mine" :resource="reviews">
    <PageSection :title="t('legal.portal.reviews.open')" :subtitle="inLocale(reviews.data.value.meta.verdicts, 'text', locale)">
      <NothingYet v-if="open.length === 0" :text="t(rows.length === 0 ? 'legal.portal.reviews.none' : 'legal.portal.reviews.noneOpen')" />
      <ReviewRows v-else :reviews="open" :entity="mine.entityId.value" own />
    </PageSection>
    <PageSection v-if="settled.length > 0" :title="t('legal.portal.reviews.settled')">
      <ReviewRows :reviews="settled" :entity="mine.entityId.value" own />
    </PageSection>
  </PortalFrame>
</template>
