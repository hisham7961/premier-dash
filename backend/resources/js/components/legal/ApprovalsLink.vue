<script setup>
/* The way to where a request is decided, for a reader who can open it. An adviser from outside cannot. */
import { computed } from 'vue';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';

const { t } = useI18n();
const opens = useOpenable();
const address = computed(() => opens('/legal/approvals'));
</script>

<template>
  <router-link v-if="address" :to="address">{{ t('legal.shared.openApprovals') }}</router-link>
</template>
