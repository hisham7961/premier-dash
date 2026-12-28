<script setup>
/* The studies of where to open next: what each one is about, and the places it compares. */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../components/DataTable.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import StudyForm from '../../components/legal/expansion/StudyForm.vue';
import UiButton from '../../components/UiButton.vue';
import { expansion as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { formatDate, formatList } from '../../lib/format.js';
import { inLanguage, nameIn } from '../../lib/legalRisk.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
const mayWrite = computed(() => useAuthStore().can('legal.manage_entities'));

const studies = useCompanyResource((signal) => api.list(signal));
const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);

const columns = computed(() => [
    { key: 'title', label: t('legal.expansion.study'), primary: true, prose: true },
    { key: 'places', label: t('legal.expansion.places'), prose: true },
    { key: 'written', label: t('legal.expansion.lastChanged') },
]);

const about = (row) => (row.is_about_a_prospect ? t('legal.expansion.notFormed') : words(row, 'legal_entity'));
const placesOf = (row) => row.places.map((place) => words(place, 'name'));
const without = (row) => row.places.filter(({ is_covered: covered }) => !covered).length;

const starting = ref(false);
const opened = (study) => router.push({ name: 'legal.expansionStudy', params: { study: study.id } });
</script>

<template>
  <LegalPage :title="t('legal.expansion.title')" :subtitle="t('legal.expansion.subtitle')">
    <template v-if="mayWrite" #actions>
      <UiButton variant="primary" @click="starting = true">{{ t('legal.expansion.start') }}</UiButton>
    </template>

    <ResourceState :resource="studies">
      <StateBlock v-if="studies.data.value.data.length === 0" state="empty" :title="t('legal.expansion.none.studies')" :body="t('legal.expansion.none.studiesNote')" :retryable="false" />
      <PageSection v-else :title="t('legal.expansion.studies')" framed>
        <DataTable :columns="columns" :rows="studies.data.value.data" :row-to="(row) => ({ name: 'legal.expansionStudy', params: { study: row.id } })">
          <template #cell-title="{ row }">
            <router-link :to="{ name: 'legal.expansionStudy', params: { study: row.id } }" class="study__title" @click.stop>{{ nameIn(words(row, 'title')) }}</router-link>
            <span class="study__under"><bdi>{{ about(row) }}</bdi></span>
          </template>
          <template #cell-places="{ row }">
            <bdi>{{ formatList(placesOf(row).map(nameIn), locale) }}</bdi>
            <span v-if="without(row) > 0" class="study__under">{{ without(row) === row.places.length ? t('legal.expansion.noneCovered') : tn('legal.expansion.placesWithout', without(row)) }}</span>
          </template>
          <template #cell-written="{ row }">
            <span class="study__cell">
              <bdi>{{ formatDate(row.recorded_at, locale) }}</bdi>
              <span class="study__under"><bdi>{{ row.author }}</bdi></span>
              <span v-if="row.version > 1" class="study__under">{{ isolateFigures(t('legal.expansion.version', { n: row.version })) }}</span>
            </span>
          </template>
        </DataTable>
      </PageSection>
    </ResourceState>

    <StudyForm v-if="mayWrite" :open="starting" @close="starting = false" @done="opened" />
  </LegalPage>
</template>

<style scoped>
.study__title { font-weight: 500; color: var(--text); text-decoration: none; }
.study__title:hover { color: var(--brand-ink); text-decoration: underline; }
.study__under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.study__cell { display: inline-block; }
@media (max-width: 640px) { .study__cell { text-align: end; } }
</style>
