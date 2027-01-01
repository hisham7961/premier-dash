<script setup>
/* A view that lays companies beside each other has nothing to say of one: whoever may see several finds the choice where it is said, and not in the bar alone. */
import { computed, ref } from 'vue';
import SeveralCompanies from '../../center/SeveralCompanies.vue';
import UiButton from '../../UiButton.vue';
import { useAuthStore } from '../../../stores/auth.js';
import { useEnterpriseStore } from '../../../stores/enterprise.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const auth = useAuthStore();
const store = useEnterpriseStore();
const choosing = ref(false);
const may = computed(() => auth.can('reports.view_combined') && store.companies.filter(store.isOpenFor).length > 1);
</script>

<template>
  <UiButton v-if="may" size="sm" variant="primary" aria-haspopup="dialog" @click="choosing = true">{{ t('strategy.web.several.choose') }}</UiButton>
  <SeveralCompanies v-if="choosing" :store="store" @close="choosing = false" />
</template>
