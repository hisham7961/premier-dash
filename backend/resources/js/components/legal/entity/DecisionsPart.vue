<script setup>
/* Everything a company's bodies decided: resolutions, meetings, amendments, delegations. */
import ActRegister from '../governance/ActRegister.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { useDecisionActs } from '../../../composables/useDecisionActs.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const { may, dialog } = useEntityRecord();
const { draft } = useDecisionActs();
</script>

<template>
  <PageSection :title="t('legal.governance.register')" :subtitle="t('legal.decision.registerBody')">
    <template v-if="may.write" #actions>
      <UiButton size="sm" :loading="dialog.opening.value === 'draft'" @click="draft()">{{ t('legal.decision.write') }}</UiButton>
    </template>
    <ActRegister filters :empty="t('legal.governance.noActs')" />
  </PageSection>
</template>
