<script setup>
/* Who runs a company, who may sign for it, and who advises it. */
import AuthorityRows from '../governance/AuthorityRows.vue';
import FactSection from './FactSection.vue';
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
  <FactSection kind="director" />
  <PageSection :title="t('legal.decision.whoSigns')" :subtitle="t('legal.decision.whoSignsBody')">
    <template v-if="may.write" #actions>
      <UiButton size="sm" :loading="dialog.opening.value === 'draft'" @click="draft(['signatory_authority', 'delegation_of_authority', 'authority_revocation'])">{{ t('legal.decision.write') }}</UiButton>
    </template>
    <AuthorityRows />
  </PageSection>
  <FactSection kind="assigned_advisor" :subtitle="t('legal.record.advisorsBody')" />
</template>
