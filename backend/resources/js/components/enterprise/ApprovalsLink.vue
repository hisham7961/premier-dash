<script setup>
/*
 * The way to where a request of the center is answered: among all requests for whoever may open that page, and for
 * anybody else to what waits for them in the tower, which has nothing to do with the legal center.
 */
import { computed } from 'vue';
import { useEnterpriseView } from '../../composables/useEnterpriseView.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';

const { t } = useI18n();
const opens = useOpenable();
const { company } = useEnterpriseView();
const address = computed(() => opens('/legal/approvals') ?? opens({ path: '/enterprise', query: { view: 'tower.decisions', ...(company.value ? { entity: company.value.id } : {}) } }));
</script>

<template>
  <router-link v-if="address" :to="address">{{ t('legal.shared.openApprovals') }}</router-link>
</template>
