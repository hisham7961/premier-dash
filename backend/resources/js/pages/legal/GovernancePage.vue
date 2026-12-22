<script setup>
/*
 * What a company's bodies decided, and who may act for it because of that.
 *
 * A decision written here is this platform's record of it. It forms, transfers and dissolves
 * nothing: what an authority did about it is another record, on the decision's own page.
 */
import { computed } from 'vue';
import ActRegister from '../../components/legal/governance/ActRegister.vue';
import AuthorityRows from '../../components/legal/governance/AuthorityRows.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import StandingSection from '../../components/legal/governance/StandingSection.vue';
import UiButton from '../../components/UiButton.vue';
import { provideEntityRecord } from '../../composables/useEntityRecord.js';
import { useDecisionActs } from '../../composables/useDecisionActs.js';
import { useI18n } from '../../i18n/index.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';

const { t } = useI18n();
const { entityId } = useLegalEntity();
const record = provideEntityRecord(entityId);
const { may, dialog } = record;
const { draft } = useDecisionActs(record);
const opening = computed(() => dialog.opening.value === 'draft');
</script>

<template>
  <LegalPage :title="t('legal.governance.title')" :subtitle="t('legal.governance.subtitle')" entity>
    <template v-if="may.write && entityId !== null" #actions>
      <UiButton variant="primary" :loading="opening" @click="draft()">{{ t('legal.decision.write') }}</UiButton>
    </template>
    <PageSection :title="t('legal.governance.register')">
      <ActRegister filters :empty="t('legal.governance.noActs')" />
    </PageSection>
    <PageSection :title="t('legal.decision.whoSigns')" :subtitle="t('legal.decision.whoSignsBody')"><AuthorityRows /></PageSection>
    <StandingSection />
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>
