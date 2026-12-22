<script setup>
/*
 * What is looked at for one entity without anybody asking: how often, when next, and what the last
 * look found.
 *
 * `?subject=` opens one of them, look by look, which is where a notice about a look leads.
 */
import { computed } from 'vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OneSubject from '../../components/legal/monitoring/OneSubject.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import WatchedSubjects from '../../components/legal/monitoring/WatchedSubjects.vue';
import { legalMonitoring as api } from '../../api/endpoints.js';
import { said } from '../../lib/legalDuty.js';
import { PASSES } from '../../lib/legalMonitoring.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useEntityResource } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const { filters, address } = useAddressFilters(['subject']);

const list = useEntityResource((entity, signal) => api.subjects(entity, signal));
const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta);

const watched = computed(() => rows.value.find(({ subject }) => subject.code === filters.value.subject) ?? null);
/** A subject nobody knows is no page: the list is shown instead. */
const chosen = computed(() => (watched.value !== null || PASSES.includes(filters.value.subject) ? filters.value.subject : null));
const title = computed(() => {
    if (watched.value) return said(watched.value.subject, locale.value);

    return chosen.value ? t(`legal.monitoring.passes.${chosen.value}`) : t('legal.monitoring.title');
});
const addressOf = (subject) => address({ subject });
</script>

<template>
  <LegalPage :title="title" :subtitle="chosen ? null : t('legal.monitoring.subtitle')" entity>
    <ResourceState :resource="list" :rows="6">
      <OneSubject v-if="chosen" :key="chosen" :subject="chosen" :watched="watched" :back="addressOf('')" />
      <StateBlock v-else-if="!meta.is_watched" state="empty" :title="t('legal.monitoring.notWatched')" :body="t('legal.monitoring.notWatchedBody')" />
      <WatchedSubjects v-else :rows="rows" :meta="meta" :address-of="addressOf" />
      <ExplainNotes :title="t('legal.monitoring.howItWorks')" :notes="[t('legal.monitoring.howRead'), t('legal.monitoring.howNew'), t('legal.monitoring.howTold')]" />
    </ResourceState>
  </LegalPage>
</template>
