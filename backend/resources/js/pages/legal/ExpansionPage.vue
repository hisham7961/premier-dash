<script setup>
/*
 * The studies of where to open next: what each asks, and of which of its places anything can be said yet.
 *
 * The place without reviewed rules that most studies wait for stands beside them, because nothing else moves them on.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PlaceWanted from '../../components/legal/expansion/PlaceWanted.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import StudyForm from '../../components/legal/expansion/StudyForm.vue';
import StudyPlaces from '../../components/legal/expansion/StudyPlaces.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { expansion as api } from '../../api/endpoints.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { placesWanted } from '../../lib/legalExpansion.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_entities'));
const mayReview = computed(() => auth.can('legal.manage_jurisdictions'));

const studies = useCompanyResource((signal) => api.list(signal));
const rows = computed(() => studies.data.value?.data ?? []);
const wanted = computed(() => placesWanted(rows.value));

const starting = ref(false);
const opened = (study) => router.push({ name: 'legal.expansionStudy', params: { study: study.id } });
</script>

<template>
  <LegalPage :title="t('legal.expansion.title')" :subtitle="t('legal.expansion.subtitle')">
    <template v-if="mayWrite" #actions>
      <UiButton :variant="wanted.length > 0 && mayReview ? 'secondary' : 'primary'" @click="starting = true">{{ t('legal.expansion.start') }}</UiButton>
    </template>

    <ResourceState :resource="studies">
      <StateBlock v-if="rows.length === 0" state="empty" shape="matrix" :title="t('legal.expansion.none.studies')" :body="t('legal.expansion.none.studiesNote')" :retryable="false" />
      <Gripping v-else :form="wanted.length > 0 ? 'step' : 'plain'" :wide="wanted.length > 0 ? 8 : 12" fills>
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('legal.expansion.studies')" :wide="12" :grips="grips"><StudyPlaces :studies="rows" /></Tile>
        </template>
        <template v-if="wanted.length > 0" #beside="{ grips }"><PlaceWanted :wanted="wanted" :may-review="mayReview" :grips="grips" /></template>
      </Gripping>
    </ResourceState>

    <StudyForm v-if="mayWrite" :open="starting" @close="starting = false" @done="opened" />
  </LegalPage>
</template>
