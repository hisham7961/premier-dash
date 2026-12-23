<script setup>
/* The way to where a request is decided, for a reader who can open it. An adviser from outside cannot. */
import OpenableLink from './OpenableLink.vue';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
</script>

<template>
  <OpenableLink to="/legal/approvals">{{ t('legal.shared.openApprovals') }}</OpenableLink>
</template>
