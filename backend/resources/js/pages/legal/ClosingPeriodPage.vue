<script setup>
/*
 * The closing of one period: how it stands and what comes next, then everything it stands on.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ClosingDocuments from '../../components/legal/closing/ClosingDocuments.vue';
import ClosingFigures from '../../components/legal/closing/ClosingFigures.vue';
import ClosingPast from '../../components/legal/closing/ClosingPast.vue';
import ClosingSigning from '../../components/legal/closing/ClosingSigning.vue';
import ClosingStanding from '../../components/legal/closing/ClosingStanding.vue';
import ClosingWork from '../../components/legal/closing/ClosingWork.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ResourceState from '../../components/ResourceState.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import StateBlock from '../../components/StateBlock.vue';
import { closing as api } from '../../api/endpoints.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { inLocale } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const VIEWS = { work: ClosingWork, figures: ClosingFigures, documents: ClosingDocuments, signing: ClosingSigning, history: ClosingPast };

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const id = useRecordId('period');

const record = useCompanyResource((signal) => api.period(id.value, signal), () => id.value);
const one = computed(() => record.data.value?.data ?? null);
const missing = computed(() => record.error.value?.status === 404);
const title = computed(() => inLocale(one.value, 'name', locale.value) ?? t('legal.closing.one'));

const dialog = useDialog(() => record.load());

const view = computed(() => (route.query.view in VIEWS ? route.query.view : 'work'));
const views = computed(() => Object.keys(VIEWS).map((value) => ({ value, label: t(`legal.closing.view.${value}`) })));
const show = (chosen) => router.replace({ query: { ...route.query, view: chosen === 'work' ? undefined : chosen } });
</script>

<template>
  <LegalPage :title="title" :whose="inLocale(one, 'company', locale)">
    <StateBlock v-if="missing" state="empty" :title="t('legal.closing.notHere')" :body="t('legal.closing.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="6">
      <ClosingStanding :one="one" :dialog="dialog" />

      <div class="views"><SegmentedTabs :model-value="view" :options="views" :aria-label="t('legal.closing.view.label')" @update:model-value="show" /></div>
      <component :is="VIEWS[view]" v-if="['work', 'documents'].includes(view)" :one="one" :dialog="dialog" />
      <TileGrid v-else><component :is="VIEWS[view]" :one="one" :dialog="dialog" /></TileGrid>

      <p class="note">{{ one.readiness.disclaimer[locale] ?? one.readiness.disclaimer.en }}</p>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.views { min-width: 0; overflow-x: auto; }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
