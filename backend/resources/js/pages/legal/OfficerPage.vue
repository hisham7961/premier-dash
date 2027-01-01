<script setup>
/*
 * The legal officer for one entity: whether it works by itself and on whose authority, how much of what it could do passes without a
 * person, and how many of its suggestions wait for one. Then the suggestions, its runs once there was more than one, and the list of what
 * it may do alone, folded. Where it was never let work there is nothing it did, so its state and that list are the page.
 *
 * `?suggestion=` marks one of the suggestions, which is where a run and a notice lead.
 */
import { computed, ref } from 'vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import OfficerLeave from '../../components/legal/officer/OfficerLeave.vue';
import OfficerMayDo from '../../components/legal/officer/OfficerMayDo.vue';
import OfficerRuns from '../../components/legal/officer/OfficerRuns.vue';
import OfficerSuggestions from '../../components/legal/officer/OfficerSuggestions.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import WhoWorksOn from '../../components/workforce/shared/WhoWorksOn.vue';
import { legalOfficer as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { said } from '../../lib/legalDuty.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const { entity, entityId } = useLegalEntity();
const name = computed(() => entity.value && asWritten(entity.value.display_name || entity.value.name));

const officer = useEntityResource((entity, signal) => api.standing(entity, signal));
const standing = computed(() => officer.data.value?.data ?? null);
const meta = computed(() => officer.data.value?.meta ?? null);
const allowed = computed(() => (standing.value?.leave?.stands ? standing.value.leave.operations : null));

const runs = ref(null);
function changed() {
    officer.load();
    runs.value?.load();
}
</script>

<template>
  <LegalPage :title="t('legal.officer.title')" :subtitle="t('legal.officer.subtitle')" entity>
    <ResourceState :resource="officer">
      <template #coming="{ state, closed, again }"><PageComing style="--coming-lead: 260px" :state="state" :told="closed" form="plain" :rows="[232, 236]" @retry="again" /></template>
      <OfficerLeave :entity="entityId" :name="name" :standing="standing" :meta="meta" @changed="changed" />
      <OfficerSuggestions v-if="standing.leave !== null" :key="entityId" :entity="entityId" @decided="officer.load()" />
      <OfficerRuns v-if="standing.last_run !== null" ref="runs" />
      <OfficerMayDo :operations="meta.operations" :allowed="allowed" :opens="standing.leave === null" />
      <WhoWorksOn kind="officer" which="legal" :entity="entityId" />
      <ListNotes :notes="[said(meta.note, locale)]" />
    </ResourceState>
    <!-- Who works as the officer is another question, and is answered though this one is not. -->
    <WhoWorksOn v-if="standing === null && officer.error.value" kind="officer" which="legal" :entity="entityId" />
  </LegalPage>
</template>
